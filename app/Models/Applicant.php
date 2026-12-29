<?php

namespace App\Models;

use App\Mail\CandidateMail;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

/** Somebody who looks for a job here. Never a user of the office: other table, other guard, other pages. */
class Applicant extends Authenticatable
{
    use HasAttachments;

    public const LEVELS = ['basic', 'good', 'fluent', 'native'];

    /** What goes with an application, besides the CV. */
    public const PROFILE = ['phone', 'city', 'headline', 'about', 'links', 'skills', 'education', 'experience', 'languages'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', 'email_verified_at' => 'datetime', 'consented_at' => 'datetime', 'blocked_at' => 'datetime', 'job_alerts' => 'boolean',
            'links' => 'array', 'skills' => 'array', 'education' => 'array', 'experience' => 'array', 'languages' => 'array',
        ];
    }

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'cv_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    /** Easier than in the office, because most people do this on a phone and only their own data is behind it. */
    public static function passwordRule(): Password
    {
        return Password::min(8)->letters()->numbers();
    }

    /** Without mail settings nobody can prove an address, so nobody is asked to. */
    public function mustVerify(): bool
    {
        return $this->email_verified_at === null && Setting::canSendMail();
    }

    /** @return array<string, bool> The parts of the profile, and whether each is filled in. */
    public function parts(): array
    {
        return [
            'headline' => filled($this->headline), 'about' => filled($this->about), 'city' => filled($this->city), 'skills' => filled($this->skills),
            'experience' => filled($this->experience), 'education' => filled($this->education), 'languages' => filled($this->languages), 'cv' => $this->cv_id !== null,
        ];
    }

    public function completeness(): int
    {
        return (int) round(collect($this->parts())->filter()->count() / count($this->parts()) * 100);
    }

    /** Older applications belong to whoever proved that the address is theirs. */
    public function claimApplications(): void
    {
        if ($this->email_verified_at) {
            JobApplication::whereNull('applicant_id')->where('email', $this->email)->update(['applicant_id' => $this->id]);
        }
    }

    /** The link works only for this address and only for somebody who is signed in to this account. */
    public function verificationUrl(): string
    {
        return URL::temporarySignedRoute('applicant.verify', now()->addDays(3), ['applicant' => $this->id, 'hash' => sha1($this->email)]);
    }

    public function sendVerification(): void
    {
        if ($this->mustVerify()) {
            $this->mail('Confirm your email address', "Dear {$this->name},\n\nPlease confirm that this is your email address. The link works for three days, in the browser where you are signed in.", 'Confirm my address', $this->verificationUrl());
        }
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->mail('Choose a new password', "Dear {$this->name},\n\nSomebody asked for a new password for your applicant account. The link works for 24 hours. If it was not you, you can ignore this email.", 'Choose a password', $this->resetUrl($token));
    }

    public function resetUrl(string $token): string
    {
        return url("/applicant/reset-password/{$token}").'?'.http_build_query(['email' => $this->email]);
    }

    public function mail(string $title, string $text, ?string $button = null, ?string $link = null): void
    {
        if (Setting::canSendMail()) {
            Mail::to($this->email)->queue((new CandidateMail($title, $text, $button, $link))->afterCommit());
        }
    }
}
