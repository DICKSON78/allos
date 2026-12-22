<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Folder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
            'documents' => $folder ? $folder->documents()->with(['creator:id,name', 'attachments' => fn ($q) => $q->orderByDesc('version')->with('user:id,name')])->orderBy('name')->get() : [],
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
