<?php

namespace App\Domain\Shipping\Enums;

/** How a line of a courier's payout list compares with the parcel. */
enum PayoutLineState: string
{
    case Ok = 'ok';
    case Short = 'short';
    case Over = 'over';
    case Charge = 'charge';     // no cash, only a charge (returned or prepaid parcel)
    case Already = 'already';   // this parcel's cash was matched before
    case Unknown = 'unknown';   // no such parcel in this shop

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Matches',
            self::Short => 'Paid too little',
            self::Over => 'Paid too much',
            self::Charge => 'Charge only',
            self::Already => 'Already paid before',
            self::Unknown => 'Parcel not found',
        };
    }

    public function chip(): string
    {
        return match ($this) {
            self::Ok => 'c-paid',
            self::Charge => 'c-draft',
            self::Short, self::Over => 'c-pending',
            self::Already, self::Unknown => 'c-failed',
        };
    }

    /** Is the money counted for an order when the payout is confirmed? */
    public function counts(): bool
    {
        return ! in_array($this, [self::Already, self::Unknown], true);
    }
}
