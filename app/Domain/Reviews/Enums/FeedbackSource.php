<?php

namespace App\Domain\Reviews\Enums;

/**
 * Where a review or product question really came from when the shop copies it in from outside the
 * website (a Facebook comment, a WhatsApp message, a phone call). Always shown next to it on the
 * shop ("via Facebook"), so shoppers can tell it apart from one written on the website.
 */
enum FeedbackSource: string
{
    case Facebook = 'facebook';
    case Messenger = 'messenger';
    case WhatsApp = 'whatsapp';
    case Instagram = 'instagram';
    case Phone = 'phone';
    case InPerson = 'in_person';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Messenger => 'Messenger',
            self::WhatsApp => 'WhatsApp',
            self::Instagram => 'Instagram',
            self::Phone => __('Phone call'),
            self::InPerson => __('In person'),
            self::Other => __('Other'),
        };
    }

    /** "via Facebook", shown to shoppers. */
    public function via(): string
    {
        return __('via :source', ['source' => $this->label()]);
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
