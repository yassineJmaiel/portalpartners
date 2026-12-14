<?php

namespace App\Portal;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/* provider.onboarded from the CRM: a provider became Active for the first time. Its portal account is
   opened here — an organisation, the provider under it, a Provider Admin who is Invited — and a one-time
   link (7 days) to choose a password is e-mailed. No password ever travels. Nothing happens twice:
   a provider already under an organisation is left alone, and an address that already has an account
   gets the provider added to its organisation instead of a second account. */
class Onboarding
{
    public const INVITE_DAYS = 7;

    /** @return array{action: string, link?: string} */
    public static function provider(array $event): array
    {
        $providerId = (string) ($event['providerId'] ?? '');
        $name = trim((string) ($event['data']['name'] ?? '')) ?: $providerId;
        $email = mb_strtolower(trim((string) ($event['data']['email'] ?? '')));
        if ($providerId === '') {
            return ['action' => 'ignored'];
        }
        if (DB::table('org_providers')->where('provider_id', $providerId)->exists()) {
            return ['action' => 'exists'];
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::warning("Portal onboarding: {$providerId} has no valid e-mail address; no account opened.");

            return ['action' => 'no-email'];
        }
        if ($user = DB::table('users')->where('email', $email)->first()) {
            DB::table('org_providers')->insert(['org_id' => $user->org_id, 'provider_id' => $providerId, 'label' => mb_substr($name, 0, 120)]);

            return ['action' => 'added'];
        }

        $org = portal_id('ORG', 3);
        $userId = portal_id('USR', 4);
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        DB::table('organisations')->insert(['id' => $org, 'name' => mb_substr($name, 0, 120), 'created_at' => iso_now()]);
        DB::table('org_providers')->insert(['org_id' => $org, 'provider_id' => $providerId, 'label' => mb_substr($name, 0, 120)]);
        DB::table('users')->insert(['id' => $userId, 'org_id' => $org, 'email' => $email, 'name' => explode('@', $email)[0], 'role' => 'Provider Admin',
            'status' => 'Invited', 'mfa' => true, 'created_at' => iso_now()]);
        DB::table('invites')->insert(['id' => portal_sha($token), 'user_id' => $userId, 'kind' => 'invite', 'expires_at' => iso_later(self::INVITE_DAYS * 86400), 'created_at' => iso_now()]);
        if (Retention::config('intake') === null) {
            Retention::setConfig('intake', ['patientAutoMatch' => 0.95, 'diagnosisConfidence' => 0.70, 'unknownIllnessDefault' => 'R69']);
        }
        if (Retention::config('eligibilityRateLimitPerHour') === null) {
            Retention::setConfig('eligibilityRateLimitPerHour', 120);
        }

        return ['action' => 'invited', 'email' => $email, 'name' => $name, 'link' => rtrim((string) config('app.url'), '/')."/accept/{$token}"];
    }

    /** sent after the transaction, so a failed send never undoes the account (the link is in the outbox) */
    public static function sendInvite(array $done): void
    {
        $days = self::INVITE_DAYS;
        Deliver::send(['channel' => 'email', 'recipient' => $done['email'], 'subject' => 'VSahha Provider Portal — votre accès / your access',
            'body' => "Bonjour,\n\n{$done['name']} a maintenant accès au portail prestataires VSahha.\nChoisissez votre mot de passe ici (lien valable {$days} jours, une seule fois) :\n{$done['link']}\n\n"
                ."Hello,\n\n{$done['name']} now has access to the VSahha Provider Portal.\nChoose your password here (link valid {$days} days, one use only):\n{$done['link']}\n\nVSahha"]);
    }
}
