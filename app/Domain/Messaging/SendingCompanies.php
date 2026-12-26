<?php

namespace App\Domain\Messaging;

/**
 * Companies offered in the drop-down of Settings → SMS and Settings → Email. Choosing one only fills in the form and shows
 * its steps: what is saved, and how it is sent, is the same as for a company the owner typed in ("Custom").
 *
 * "fill" = values of the page's boxes. "plan" = what the
 * free or small plan gave in December 2026, only shown: the owner decides about limits.
 * "tested" is false when the company has no public page to compare with.
 */
final class SendingCompanies
{
    public const CUSTOM = 'custom';

    private const MAIL = [
        'brevo' => [
            'label' => 'Brevo', 'about' => '300 emails a day free', 'hosts' => ['smtp-relay.brevo.com'],
            'steps' => [
                ['Make a free account.', 'https://www.brevo.com'],
                ['In Brevo, add your domain on the page for senders and domains. Brevo shows a few records: add them where you manage your domain (for example Cloudflare), then let Brevo check them.'],
                ['Open "SMTP & API". Copy the login into "SMTP login" here.', 'https://app.brevo.com/settings/keys/smtp'],
                ['On the same page make an SMTP key and paste it into "SMTP key" here. An API key or your Brevo password does not work.'],
            ],
            'username' => 'SMTP login', 'password' => 'SMTP key',
            'fill' => ['host' => 'smtp-relay.brevo.com', 'port' => '587', 'encryption' => 'tls'],
            'plan' => 'Free plan: 300 emails a day.', 'tested' => true,
        ],
        'resend' => [
            'label' => 'Resend', 'about' => '100 a day, 3,000 a month free', 'hosts' => ['smtp.resend.com'],
            'steps' => [
                ['Make a free account.', 'https://resend.com'],
                ['Add your domain. Resend shows a few records: add them where you manage your domain (for example Cloudflare), then press verify.', 'https://resend.com/domains'],
                ['Make an API key and paste it into "API key" here. Resend shows it only once.', 'https://resend.com/api-keys'],
            ],
            'username' => null, 'password' => 'API key',
            'fill' => ['host' => 'smtp.resend.com', 'port' => '587', 'encryption' => 'tls', 'username' => 'resend'],
            'plan' => 'Free plan: 100 emails a day and 3,000 a month.', 'tested' => true,
        ],
        'smtp2go' => [
            'label' => 'SMTP2GO', 'about' => '200 a day, 1,000 a month free', 'hosts' => ['mail.smtp2go.com'],
            'steps' => [
                ['Make a free account.', 'https://www.smtp2go.com'],
                ['Add and verify your domain as a sender. Before that only 25 emails an hour are sent.'],
                ['Open "Sending", then "SMTP Users", and add a user. Copy its username and password into the boxes here.'],
            ],
            'username' => 'SMTP username', 'password' => 'SMTP password',
            'fill' => ['host' => 'mail.smtp2go.com', 'port' => '2525', 'encryption' => 'tls'],
            'plan' => 'Free plan: 200 emails a day and 1,000 a month.', 'tested' => true,
        ],
        'gmail' => [
            'label' => 'Gmail', 'about' => 'about 500 a day, no domain needed', 'hosts' => ['smtp.gmail.com'],
            'steps' => [
                ['Switch on 2-Step Verification in your Google account.', 'https://myaccount.google.com/security'],
                ['Make an app password and paste its 16 letters here. Your normal Google password does not work.', 'https://myaccount.google.com/apppasswords'],
                ['Write your full Gmail address as "Gmail address" here, and the same one as "From email" at the top.'],
                ['When you change your Google password, make a new app password.'],
            ],
            'username' => 'Gmail address', 'password' => 'App password',
            'fill' => ['host' => 'smtp.gmail.com', 'port' => '587', 'encryption' => 'tls'],
            'plan' => 'A free Gmail address: about 500 emails a day.', 'tested' => true,
        ],
        'zoho' => [
            'label' => 'Zoho Mail', 'about' => 'for a Zoho mailbox you already have', 'hosts' => ['smtp.zoho.com', 'smtppro.zoho.com'],
            'steps' => [
                ['You need a mailbox at Zoho Mail.', 'https://www.zoho.com/mail/'],
                ['Write its full address as "Zoho address" here, and the same one as "From email" at the top. Zoho refuses any other sender.'],
                ['Enter the mailbox password. If you use two-factor sign-in, make an app password in your Zoho account and use that.'],
                ['Paid plan with your own domain? Open "Technical details" and change the host to smtppro.zoho.com.'],
            ],
            'username' => 'Zoho address', 'password' => 'Password or app password',
            'fill' => ['host' => 'smtp.zoho.com', 'port' => '587', 'encryption' => 'tls'],
            'plan' => null, 'tested' => true,
        ],
    ];

    /** "sender": none | optional | required. */
    private const SMS = [
        'greenweb' => [
            'label' => 'Green Web', 'about' => 'Bangladesh, small packages', 'hosts' => ['api.bdbulksms.net'],
            'steps' => [
                ['Make an account and buy an SMS package.', 'https://www.greenweb.com.bd'],
                ['In their panel, make a token for the SMS API and paste it into "Token" here.'],
            ],
            'sender' => 'none', 'key' => 'Token', 'secret' => null,
            'fill' => ['customUrl' => 'https://api.bdbulksms.net/api.php', 'customMethod' => 'form', 'customFields' => "token = {api_key}\nto = {phoneplus}\nmessage = {message}",
                'customHeaders' => '', 'customSuccess' => 'SMS Sent Successfully'],
            'plan' => 'Small package: 250 SMS for about ৳90 (৳0.36 each), to use within 3 months.', 'tested' => false,
        ],
        'alpha' => [
            'label' => 'Alpha SMS', 'about' => 'Bangladesh, sms.net.bd', 'hosts' => ['api.sms.net.bd'],
            'steps' => [
                ['Make an account and add balance.', 'https://alpha.net.bd/SMS/'],
                ['In their SMS panel open the page "API". Copy the key into "API key" here.'],
                ['Leave "Sender ID" empty, unless they approved one for you.'],
            ],
            'sender' => 'optional', 'sender_field' => 'sender_id', 'key' => 'API key', 'secret' => null,
            'fill' => ['customUrl' => 'https://api.sms.net.bd/sendsms', 'customMethod' => 'form', 'customFields' => "api_key = {api_key}\nto = {phone88}\nmsg = {message}",
                'customHeaders' => '', 'customSuccess' => 'Request successfully submitted'],
            'plan' => null, 'tested' => true,
        ],
        'bulksmsbd' => [
            'label' => 'Bulk SMS BD', 'about' => 'Bangladesh, needs a sender ID', 'hosts' => ['bulksmsbd.net'],
            'steps' => [
                ['Make an account and add balance.', 'https://bulksmsbd.net'],
                ['In their panel copy the API key and your sender ID into the boxes here.'],
                ['Look for "IP White List" in their panel. Switch it off, or add the internet address (IP) of your server.'],
            ],
            'sender' => 'required', 'key' => 'API key', 'secret' => null,
            'fill' => ['customUrl' => 'https://bulksmsbd.net/api/smsapi', 'customMethod' => 'form',
                'customFields' => "api_key = {api_key}\nsenderid = {sender}\nnumber = {phone88}\nmessage = {message}\ntype = {type}", 'customHeaders' => '', 'customSuccess' => '"response_code":202'],
            'plan' => null, 'tested' => false,
        ],
        'twilio' => [
            'label' => 'Twilio', 'about' => 'worldwide, usually costs more in Bangladesh', 'hosts' => ['api.twilio.com'],
            'steps' => [
                ['Make an account.', 'https://www.twilio.com'],
                ['On the first page of their console, copy the Account SID and the Auth Token into the boxes here.', 'https://console.twilio.com'],
                ['Get a phone number (or an approved sender name) there and write it as "Sender ID" here, like +15551234567.'],
                ['A trial account only sends to numbers you verified at Twilio. Check their price for your country first.'],
            ],
            'sender' => 'required', 'key' => 'Account SID', 'secret' => 'Auth Token',
            'fill' => ['customUrl' => 'https://api.twilio.com/2010-04-01/Accounts/{api_key}/Messages.json', 'customMethod' => 'form',
                'customFields' => "To = {phoneplus}\nFrom = {sender}\nBody = {message}", 'customHeaders' => 'Authorization = Basic {basic_auth}', 'customSuccess' => '"status":"queued" | "status":"accepted"'],
            'plan' => null, 'tested' => true,
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function sms(): array
    {
        return self::SMS;
    }

    /** @return array<string, array<string, mixed>> */
    public static function mail(): array
    {
        return self::MAIL;
    }

    /**
     * The company this website name belongs to, or "custom".
     *
     * @param  array<string, array<string, mixed>>  $companies
     */
    public static function byHost(array $companies, string $host): string
    {
        foreach ($companies as $key => $company) {
            if (in_array(strtolower(trim($host)), $company['hosts'], true)) {
                return $key;
            }
        }

        return self::CUSTOM;
    }
}
