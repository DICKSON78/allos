<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Contact;
use App\Models\CrmEmail;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Webklex\PHPIMAP\Message;

/** Reads the mailbox of sales. Emails go to the client or lead they come from, and strangers become leads. */
class SalesMailbox extends Mailbox
{
    protected function settings(): array
    {
        $s = Setting::crm();

        return ['on' => $s['sales_mailbox_on'] === '1', 'host' => $s['sales_imap_host'], 'port' => $s['sales_imap_port'], 'username' => $s['sales_imap_username'], 'password' => Setting::secret('sales_imap_password'), 'folder' => $s['sales_imap_folder'], 'since' => $s['sales_mailbox_since']];
    }

    protected function unreadable(Message $mail): void
    {
        Notification::send(User::active()->permission('crm.manage')->get(), new OfficeNotification('An email to sales could not be read', Str::limit("From {$mail->getFrom()->first()?->mail}. Open the mailbox to read it.", 200), '/office/crm/emails', mail: true));
    }

    public function take(Message $mail): ?CrmEmail
    {
        $head = $this->headers((string) $mail->getHeader()?->raw);
        $email = Str::lower(trim((string) $mail->getFrom()->first()?->mail));
        $robot = ! filter_var($email, FILTER_VALIDATE_EMAIL) || $this->isRobot($head, $email);

        if ($robot) {
            return $this->forSales($mail, $head, $email, true);
        }

        return CrmEmail::firstWhere('message_id', $this->id($head, $email, $mail)) ?? $this->forSales($mail, $head, $email, false) ?? $this->toSales($mail, $head, $email, $this->sender($mail, $email));
    }

    private function sender(Message $mail, string $email): Client|Lead
    {
        $known = Contact::with('client')->where('email', $email)->latest('id')->first()?->client ?? Client::where('email', $email)->latest('id')->first()
            ?? Lead::open()->where('email', $email)->latest('id')->first();

        if ($known) {
            return $known;
        }

        $subject = $this->subject((string) $mail->getSubject());
        $lead = Lead::create(['name' => $this->name($mail, $email), 'email' => $email, 'source' => 'email', 'status' => 'new', 'message' => $subject]);
        $lead->record('came by email');
        app(AutomationService::class)->arrived($lead);

        return $lead;
    }
}
