<?php

namespace App\Domain\Questions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use App\Domain\Questions\Models\ProductQuestion;
use App\Domain\Reviews\Enums\FeedbackSource;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The shop's side of product questions: answer (or change the answer), hide, delete. */
class QuestionService
{
    public function __construct(private SmsService $sms) {}

    /** Save the answer; the first answer texts the shopper once (if that SMS is switched on). */
    public function answer(ProductQuestion $question, string $answer, User $by): void
    {
        $first = $question->answered_at === null;
        $question->forceFill(['answer' => trim($answer), 'answered_by' => $by->id, 'answered_at' => $question->answered_at ?? now()])->save();

        $phone = $question->customer?->phone;
        if (! $first || ! $phone || $question->is_hidden || ! SmsTemplates::isEnabled('question_answered') || ! $this->sms->isAvailable()) {
            return;
        }
        $product = $question->product;
        try {
            $this->sms->send($phone, SmsTemplates::renderProduct('question_answered', (string) $product?->name, $product ? $product->url().'#questions' : route('account')), 'question_answered', 'question:'.$question->id);
        } catch (Throwable $e) {
            Log::warning('Question answered SMS failed', ['question' => $question->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * A question a customer really asked outside the website (Facebook, WhatsApp, a call), copied in
     * by staff with the customer's name and where it was asked, optionally with the shop's answer.
     * Nobody is texted: there is no account behind it.
     */
    public function addFromOutside(Product $product, string $askerName, string $question, FeedbackSource $source, User $by, ?string $answer = null, ?CarbonInterface $askedOn = null): ProductQuestion
    {
        $at = $askedOn && $askedOn->isPast() && ! $askedOn->isToday() ? $askedOn->copy()->setTime(12, 0) : now();
        $answer = filled($answer) ? trim((string) $answer) : null;

        $q = new ProductQuestion;
        $q->forceFill([
            'product_id' => $product->id,
            'customer_id' => null,
            'asker_name' => mb_substr(trim(strip_tags($askerName)), 0, 80),
            'question' => trim($question),
            'answer' => $answer,
            'answered_by' => $answer ? $by->id : null,
            'answered_at' => $answer ? now() : null,
            'source' => $source,
            'added_by' => $by->id,
            'created_at' => $at,
            'updated_at' => now(),
        ])->save();

        return $q;
    }

    /** Remove the answer: the question goes back to "waiting". */
    public function clearAnswer(ProductQuestion $question): void
    {
        $question->forceFill(['answer' => null, 'answered_by' => null, 'answered_at' => null])->save();
    }
}
