<?php

namespace App\Livewire\Admin\Questions;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Questions\Models\ProductQuestion;
use App\Domain\Questions\QuestionService;
use App\Domain\Reviews\Enums\FeedbackSource;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Product questions from signed-in shoppers: answer, change the answer, hide or delete. Staff can also
 * add a question a customer really asked elsewhere (Facebook, WhatsApp...), with its answer.
 */
#[Layout('layouts::admin')]
#[Title('Product questions')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $status = 'waiting';

    #[Url]
    public string $search = '';

    public ?int $editing = null;

    public string $answer = '';

    /** @var array<int|string, string> quick answers typed under unanswered questions, by question id */
    public array $answers = [];

    /** "Add question" popup: a question a customer asked on Facebook, WhatsApp, by phone... */
    public bool $formOpen = false;

    public ?int $productId = null;

    public string $askerName = '';

    public string $source = 'facebook';

    public string $askedOn = '';

    public string $newQuestion = '';

    public string $newAnswer = '';

    public function mount(): void
    {
        $this->authorize(P::ManageQuestions->value);
    }

    public function openAdd(): void
    {
        $this->authorize(P::ManageQuestions->value);
        $this->resetAddForm();
        $this->askedOn = now()->toDateString();
        $this->formOpen = true;
    }

    public function cancelAdd(): void
    {
        $this->resetAddForm();
    }

    public function addQuestion(QuestionService $questions, AuditLogger $audit): void
    {
        $this->authorize(P::ManageQuestions->value);
        $this->validate([
            'productId' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'askerName' => ['required', 'string', 'max:80'],
            'source' => ['required', Rule::enum(FeedbackSource::class)],
            'askedOn' => ['nullable', 'date', 'after:2000-01-01', 'before_or_equal:today'],
            'newQuestion' => ['required', 'string', 'min:5', 'max:500'],
            'newAnswer' => ['nullable', 'string', 'min:2', 'max:2000'],
        ], [
            'productId.required' => 'Choose the product the customer asked about.',
            'askedOn.before_or_equal' => 'The date cannot be in the future.',
        ], ['productId' => 'product', 'askerName' => 'customer name', 'askedOn' => 'date', 'newQuestion' => 'question', 'newAnswer' => 'answer']);

        $question = $questions->addFromOutside(
            Product::query()->findOrFail($this->productId),
            $this->askerName,
            $this->newQuestion,
            FeedbackSource::from($this->source),
            Auth::user(),
            $this->newAnswer ?: null,
            $this->askedOn !== '' ? Carbon::parse($this->askedOn) : null,
        );
        $audit->log('question.added', $question, [], ['source' => $question->source?->value, 'answered' => $question->isAnswered()]);
        $this->resetAddForm();
        $this->status = $question->isAnswered() ? 'answered' : 'waiting';
        $this->resetPage();
        $this->dispatch('hs-toast', message: $question->isAnswered() ? 'Question and answer added. They show on the product page.' : 'Question added. Answer it to show it on the product page.');
    }

    private function resetAddForm(): void
    {
        $this->reset('formOpen', 'productId', 'askerName', 'source', 'askedOn', 'newQuestion', 'newAnswer');
        $this->resetValidation();
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageQuestions->value);
        $this->editing = $id;
        $this->answer = (string) ProductQuestion::query()->whereKey($id)->value('answer');
        $this->resetErrorBag();
    }

    public function saveAnswer(QuestionService $questions, AuditLogger $audit): void
    {
        $this->authorize(P::ManageQuestions->value);
        $this->validate(['answer' => ['required', 'string', 'min:2', 'max:2000']], attributes: ['answer' => 'answer']);
        $question = ProductQuestion::query()->findOrFail($this->editing);
        $questions->answer($question, $this->answer, Auth::user());
        $audit->log('question.answered', $question);
        $this->reset('editing', 'answer');
    }

    /** "Post answer" under an unanswered question (no separate edit step). */
    public function postAnswer(int $id, QuestionService $questions, AuditLogger $audit): void
    {
        $this->authorize(P::ManageQuestions->value);
        $this->validate(['answers.'.$id => ['required', 'string', 'min:2', 'max:2000']], attributes: ['answers.'.$id => 'answer']);
        $question = ProductQuestion::query()->findOrFail($id);
        $questions->answer($question, (string) $this->answers[$id], Auth::user());
        $audit->log('question.answered', $question);
        unset($this->answers[$id]);
        $this->dispatch('hs-toast', message: 'Answer posted. It shows on the product page.');
    }

    public function clearAnswer(int $id, QuestionService $questions, AuditLogger $audit): void
    {
        $this->authorize(P::ManageQuestions->value);
        $question = ProductQuestion::query()->findOrFail($id);
        $questions->clearAnswer($question);
        $audit->log('question.answer_removed', $question);
    }

    public function toggleHidden(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageQuestions->value);
        $question = ProductQuestion::query()->findOrFail($id);
        $question->forceFill(['is_hidden' => ! $question->is_hidden])->save();
        $audit->log($question->is_hidden ? 'question.hidden' : 'question.shown', $question);
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageQuestions->value);
        $question = ProductQuestion::query()->findOrFail($id);
        $audit->log('question.deleted', $question, ['product_id' => $question->product_id, 'question' => $question->question]);
        $question->delete();
        if ($this->editing === $id) {
            $this->reset('editing', 'answer');
        }
    }

    public function render(): View
    {
        $questions = ProductQuestion::query()
            ->with(['product:id,name,slug,deleted_at', 'customer:id,name,phone', 'answerer:id,name', 'adder:id,name'])
            ->when($this->status === 'waiting', fn ($q) => $q->whereNull('answered_at')->where('is_hidden', false))
            ->when($this->status === 'answered', fn ($q) => $q->whereNotNull('answered_at')->where('is_hidden', false))
            ->when($this->status === 'hidden', fn ($q) => $q->where('is_hidden', true))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('question', 'like', '%'.$this->search.'%')
                ->orWhere('answer', 'like', '%'.$this->search.'%')
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$this->search.'%'))))
            ->latest('id')
            ->paginate(10);

        return view('livewire.admin.questions.index', [
            'questions' => $questions,
            'waitingCount' => ProductQuestion::query()->whereNull('answered_at')->where('is_hidden', false)->count(),
            'answeredCount' => ProductQuestion::query()->whereNotNull('answered_at')->where('is_hidden', false)->count(),
            'hiddenCount' => ProductQuestion::query()->where('is_hidden', true)->count(),
            'canSeePhone' => Auth::user()->can(P::ViewCustomerPhone->value),
            'products' => $this->formOpen ? Product::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'sources' => FeedbackSource::options(),
        ]);
    }
}
