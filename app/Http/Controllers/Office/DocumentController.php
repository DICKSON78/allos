<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentSigner;
use App\Models\Folder;
use App\Models\Setting;
use App\Models\Signature;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $folderId = $request->validate(['folder' => ['nullable', 'integer']])['folder'] ?? null;
        $folder = $folderId ? Folder::visibleTo($request->user())->findOrFail($folderId) : null;

        return Inertia::render('office/documents', [
            'folders' => Folder::visibleTo($request->user())->withCount('documents')->orderBy('name')->get(),
            'folder' => $folder,
            'toSign' => DocumentSigner::with('document:id,name')->where('user_id', $request->user()->id)->whereNull('signed_at')->latest('id')->get(['id', 'document_id']),
            'documents' => $folder ? $folder->documents()->withCount(['signers', 'signers as signed_count' => fn ($q) => $q->whereNotNull('signed_at')])->with(['creator:id,name', 'attachments' => fn ($q) => $q->orderByDesc('version')->with('user:id,name')])->orderBy('name')->get() : [],
            'roles' => array_keys(config('office.roles')),
        ]);
    }

    public function storeFolder(Request $request): RedirectResponse
    {
        $folder = Folder::create([...$this->folder($request), 'created_by' => $request->user()->id]);

        return $this->done('Folder created.', "/office/documents?folder={$folder->id}");
    }

    public function updateFolder(Request $request, Folder $folder): RedirectResponse
    {
        $folder->update($this->folder($request));

        return $this->done('Folder updated.');
    }

    public function destroyFolder(Folder $folder): RedirectResponse
    {
        abort_if($folder->documents()->exists(), 422, 'Move or delete the documents in this folder first.');
        $folder->delete();

        return $this->done('Folder deleted.', '/office/documents');
    }

    public function store(Request $request, int $folder): RedirectResponse
    {
        $folder = Folder::visibleTo($request->user())->findOrFail($folder);
        $request->validate(['file' => $this->file(), 'name' => ['nullable', 'string', 'max:255']]);
        $file = $request->file('file');

        DB::transaction(function () use ($folder, $file, $request) {
            $name = $request->input('name') ?: mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 255);
            $folder->documents()->create(['name' => $name, 'created_by' => $request->user()->id])->attach($file, $request->user()->id);
        });

        return $this->done('Document uploaded.');
    }

    public function show(Request $request, Document $document): Response
    {
        $folder = $this->mayRead($request, $document);

        return Inertia::render('office/document', [
            'document' => $document->load(['creator:id,name', 'attachments' => fn ($q) => $q->orderByDesc('version')->with('user:id,name'), 'signers' => fn ($q) => $q->with('user:id,name,job_title', 'signatures')->orderByDesc('version')->orderBy('id')]),
            'folder' => $folder->only('id', 'name'), 'canManage' => $this->owns($request, $document), 'users' => User::options(),
            'folders' => Folder::visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** New name, or another folder. */
    public function update(Request $request, Document $document): RedirectResponse
    {
        $this->mayRead($request, $document);
        abort_unless($this->owns($request, $document), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'folder_id' => ['required', 'integer']]);
        Folder::visibleTo($request->user())->findOrFail($data['folder_id']);
        $document->update($data);

        return $this->done('Document updated.');
    }

    /** Asks people to sign the newest version. */
    public function askSignatures(Request $request, Document $document): RedirectResponse
    {
        $this->mayRead($request, $document);
        abort_unless($this->owns($request, $document), 403);
        $data = $request->validate(['everybody' => ['boolean'], 'user_ids' => ['array', 'required_unless:everybody,true,1'], 'user_ids.*' => [$this->activeUser()]]);
        $people = User::active()->when(! ($data['everybody'] ?? false), fn ($q) => $q->whereKey($data['user_ids'] ?? []))->get();
        $blocked = $people->reject(fn (User $u) => Folder::visibleTo($u)->whereKey($document->folder_id)->exists());

        if (! ($data['everybody'] ?? false) && $blocked->isNotEmpty()) {
            throw ValidationException::withMessages(['user_ids' => $blocked->pluck('name')->join(', ').' cannot open this folder.']);
        }

        $version = (int) $document->attachments()->max('version');
        $new = $people->diff($blocked)->filter(fn (User $u) => $document->signers()->firstOrCreate(['user_id' => $u->id, 'version' => $version], ['requested_by' => $request->user()->id])->wasRecentlyCreated);
        Notification::send($new->where('id', '!=', $request->user()->id), new OfficeNotification('Please sign a document', $document->name, "/office/documents/{$document->id}", mail: true));

        return $this->done("Asked {$new->count()} people to sign.");
    }

    public function sign(Request $request, Document $document): RedirectResponse
    {
        $this->mayRead($request, $document);
        $request->validate(['signature' => ['required', new SignatureRule]]);
        $signer = $document->signers()->where('user_id', $request->user()->id)->whereNull('signed_at')->latest('version')->firstOrFail();
        $file = $document->attachments()->where('version', $signer->version)->firstOrFail();

        DB::transaction(function () use ($signer, $request, $file) {
            // The hash ties the signature to exactly this file.
            $signer->sign($request, 'read', Storage::disk('local')->get($file->path));
            $signer->update(['signed_at' => now()]);
        });

        return $this->done('Document signed.');
    }

    public function withdrawSigner(Request $request, Document $document, int $signer): RedirectResponse
    {
        abort_unless($this->owns($request, $document), 403);
        $document->signers()->whereNull('signed_at')->findOrFail($signer)->delete();

        return $this->done('Request withdrawn.');
    }

    /** A sheet with everybody who signed. */
    public function signatures(Request $request, Document $document): \Illuminate\Http\Response
    {
        $this->mayRead($request, $document);
        abort_unless($this->owns($request, $document), 403);

        return Pdf::loadView('pdf.signatures', ['document' => $document, 'signers' => $document->signers()->with('user', 'signatures')->orderByDesc('version')->orderBy('id')->get(), 'company' => Setting::company()])->download('signatures.pdf');
    }

    private function mayRead(Request $request, Document $document): Folder
    {
        return Folder::visibleTo($request->user())->findOrFail($document->folder_id);
    }

    private function owns(Request $request, Document $document): bool
    {
        return $document->created_by === $request->user()->id || $request->user()->can('documents.manage');
    }

    public function version(Request $request, Document $document): RedirectResponse
    {
        Folder::visibleTo($request->user())->findOrFail($document->folder_id);
        $request->validate(['file' => $this->file()]);

        DB::transaction(function () use ($document, $request) {
            Document::lockForUpdate()->find($document->id);
            $document->attach($request->file('file'), $request->user()->id, (int) $document->attachments()->max('version') + 1);
        });

        return $this->done('New version uploaded.');
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        Folder::visibleTo($request->user())->findOrFail($document->folder_id);
        abort_unless($document->created_by === $request->user()->id || $request->user()->can('documents.manage'), 403);
        if ($document->signers()->whereNotNull('signed_at')->exists() && ! $request->user()->can('documents.manage')) {
            throw ValidationException::withMessages(['document' => 'People signed this document, so only those who manage documents can delete it.']);
        }

        Signature::where('signable_type', (new DocumentSigner)->getMorphClass())->whereIn('signable_id', $document->signers()->select('id'))->delete();
        AttachmentController::purge($document);
        $document->delete();

        return $this->done('Document deleted.');
    }

    private function file(): array
    {
        return ['required', 'file', 'max:'.config('office.max_upload_kb')];
    }

    private function folder(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'roles' => ['array'], 'roles.*' => [Rule::in(array_keys(config('office.roles')))]]);

        return ['name' => $data['name'], 'roles' => ($data['roles'] ?? []) ?: null];
    }
}
