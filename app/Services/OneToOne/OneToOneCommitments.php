<?php

namespace App\Services\OneToOne;

use App\Models\OneToOneCommitment;
use App\Models\OneToOneRequest;
use App\Notifications\OneToOneCommitmentNotification;
use App\Services\Features;
use Illuminate\Http\Request;

/** Primo passo dopo il 1:1 (feature flag one_to_one_commitments, spento di default). */
class OneToOneCommitments
{
    public const FLAG = 'one_to_one_commitments';

    /** Voto da cui si chiede il primo passo; con 5 stelle è obbligatorio. */
    public const MIN_RATING = 4;

    /** Risposte necessarie prima di mostrare la percentuale di tutta Kommunity. */
    public const COMMUNITY_MIN = 20;

    public static function enabled(): bool
    {
        return Features::enabled(self::FLAG);
    }

    /** @return array{mine:?OneToOneCommitment, theirs:?OneToOneCommitment} */
    public function for(OneToOneRequest $oto, int $userId): array
    {
        $rows = self::enabled()
            ? OneToOneCommitment::query()->where('one_to_one_request_id', $oto->id)->get()
            : collect();

        return [
            'mine'   => $rows->firstWhere('author_id', $userId),
            'theirs' => $rows->firstWhere('recipient_id', $userId),
        ];
    }

    /** Regole del modulo di feedback. Chi corregge un vecchio feedback da 5 stelle non è obbligato; un passo già verificato non si cambia più. */
    public function rules(Request $request, ?OneToOneCommitment $current, bool $firstFeedback): array
    {
        $rating = (int) $request->input('rating');
        if (! self::enabled() || $rating < self::MIN_RATING || $current?->outcome !== null) {
            return [];
        }

        // Chi corregge il testo dopo la scadenza può tenere la data che aveva già scritto
        $sameDate = $current !== null && $request->input('step_due') === $current->due_on->format('Y-m-d');

        return [
            'step_text' => [$rating === 5 && ($firstFeedback || $current) ? 'required' : 'nullable', 'string', 'min:5', 'max:300'],
            'step_due'  => ['nullable', 'required_with:step_text', 'date_format:Y-m-d', ...($sameDate ? [] : [
                'after_or_equal:today', 'before_or_equal:' . now()->addMonthsNoOverflow(OneToOneCommitment::MAX_MONTHS)->toDateString(),
            ])],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'step_text.required'      => __('oto.step_text_required'),
            'step_text.min'           => __('oto.step_text_required'),
            'step_due.required_with'  => __('oto.step_due_required'),
            'step_due.date_format'    => __('oto.step_due_required'),
            'step_due.after_or_equal' => __('oto.step_due_range', ['months' => OneToOneCommitment::MAX_MONTHS]),
            'step_due.before_or_equal' => __('oto.step_due_range', ['months' => OneToOneCommitment::MAX_MONTHS]),
        ];
    }

    /**
     * Salva, aggiorna o toglie il primo passo insieme al feedback.
     * Restituisce il passo solo se è nuovo (l'altra persona va avvisata).
     */
    public function save(OneToOneRequest $oto, int $authorId, int $recipientId, int $rating, ?string $text, ?string $due): ?OneToOneCommitment
    {
        if (! self::enabled()) {
            return null;
        }

        $current = OneToOneCommitment::query()->where('one_to_one_request_id', $oto->id)->where('author_id', $authorId)->first();
        if ($current?->outcome !== null) {
            return null;
        }

        $text = trim((string) $text);
        if ($rating < self::MIN_RATING || $text === '' || ! $due) {
            $current?->delete();

            return null;
        }

        if ($current) {
            $current->fill(['text' => $text]);
            if ($current->due_on->format('Y-m-d') !== $due) {
                $current->fill(['due_on' => $due, 'reminded_at' => null, 'asked_at' => null]);
            }
            $current->save();

            return null;
        }

        return OneToOneCommitment::query()->create([
            'one_to_one_request_id' => $oto->id, 'author_id' => $authorId, 'recipient_id' => $recipientId,
            'text' => $text, 'due_on' => $due,
        ]);
    }

    public function answer(OneToOneCommitment $commitment, string $outcome): void
    {
        $wasKept = $commitment->isKept();
        $commitment->update(['outcome' => $outcome, 'answered_at' => now()]);

        // "Non ho saputo più nulla" non viene detto all'autore: per ora lo vedono solo gli admin.
        if ($commitment->isKept() && ! $wasKept) {
            $this->notify($commitment, OneToOneCommitmentNotification::KEPT);
        }
    }

    public function notify(OneToOneCommitment $commitment, string $stage): bool
    {
        $user = in_array($stage, [OneToOneCommitmentNotification::CREATED, OneToOneCommitmentNotification::ASK], true)
            ? $commitment->recipient
            : $commitment->author;
        if (! $user) {
            return false;
        }

        try {
            $notification = new OneToOneCommitmentNotification($commitment, $stage);
            if ($user->locale) {
                $notification->locale($user->locale);
            }
            $user->notify($notification);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Quanti passi su cento vengono mantenuti in tutta la community; null finché le risposte sono poche. */
    public function communityRate(): ?int
    {
        $answers = OneToOneCommitment::query()->whereNotNull('outcome')->count();

        return $answers < self::COMMUNITY_MIN ? null
            : (int) round(OneToOneCommitment::query()->whereIn('outcome', OneToOneCommitment::KEPT)->count() * 100 / $answers);
    }

    /** Primi passi degli altri che aspettano la risposta di questa persona. */
    public function toAnswer(int $userId): int
    {
        return self::enabled()
            ? OneToOneCommitment::query()->where('recipient_id', $userId)->whereNull('outcome')->where('due_on', '<=', today())->count()
            : 0;
    }

    /** Passi mantenuti da una persona nell'ultimo anno (contano per l'affidabilità). */
    public static function keptBy(int $userId): int
    {
        if (! Features::isOn(self::FLAG)) {
            return 0;
        }

        return OneToOneCommitment::query()->where('author_id', $userId)
            ->whereIn('outcome', OneToOneCommitment::KEPT)
            ->where('answered_at', '>=', now()->subYear())
            ->count();
    }
}
