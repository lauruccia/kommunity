<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\MemberSubscription;
use App\Models\SubscriptionPlan;
use App\Notifications\ActivityNotification;
use App\Services\Activity;
use App\Services\DiscountCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    /** Pagina piani: mostra i piani attivi */
    public function index(Request $request, DiscountCodes $codes): View
    {
        $plans = SubscriptionPlan::active()->get();

        abort_if($plans->isEmpty(), 404);

        $user  = auth()->user();

        $currentSubscription = $user->activeSubscription()
            ?? $user->pendingSubscription();

        return view('subscriptions.index', compact('plans', 'currentSubscription') + [
            'discountCode' => $request->string('codice')->limit(60, '')->toString() ?: $codes->remembered($user)?->code,
        ]);
    }

    /** Link mandato con il codice: chi è iscritto va all'abbonamento, chi non lo è alla registrazione su invito */
    public function open(Request $request, DiscountCodes $codes, string $code): RedirectResponse
    {
        $discount = $codes->find($code);
        $target = route('subscriptions.index', $discount ? ['codice' => $discount->code] : []);

        if ($request->user()) {
            return $discount ? redirect($target) : redirect($target)->with('error', __('subscription.code_invalid'));
        }

        $register = $codes->registerUrl($discount, $request->string('da')->toString());
        if (! $register) {
            return redirect()->route('login')->with('error', __('subscription.link_invalid'));
        }

        // Per chi dalla registrazione passa ad "Hai già un account?"
        $request->session()->put(['discount_code' => $discount?->code, 'url.intended' => $target]);

        return $discount ? redirect($register) : redirect($register)->with('error', __('subscription.link_code_expired'));
    }

    /** Quanto si paga con un codice sconto: la risposta compare nel modulo prima dell'invio */
    public function quote(Request $request, DiscountCodes $codes): JsonResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'integer'], 'code' => ['required', 'string', 'max:60']]);
        $plan = SubscriptionPlan::query()->where('is_active', true)->findOrFail($data['plan_id']);
        $code = $codes->find($data['code']);

        if (! $code || $plan->priceFor('yearly') <= 0) {
            return response()->json(['ok' => false, 'message' => __($code ? 'subscription.code_not_for_plan' : 'subscription.code_invalid')]);
        }

        $due = DiscountCodes::discounted($plan->priceFor('yearly'), $code->percent);

        return response()->json([
            'ok' => true,
            'free' => $due <= 0,
            'message' => __($due <= 0 ? 'subscription.code_ok_free' : 'subscription.code_ok', [
                'percent' => $code->percent,
                'price' => DiscountCodes::money($due),
                'full' => DiscountCodes::money($plan->priceFor('yearly')),
            ]),
        ]);
    }

    /** Il membro invia richiesta di abbonamento */
    public function request(Request $request, DiscountCodes $codes): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id'          => [
                'required',
                Rule::exists('subscription_plans', 'id')->where('is_active', true),
            ],
            'billing'          => ['nullable', 'in:monthly,yearly'],
            'discount_code'    => ['nullable', 'string', 'max:60'],
            'payment_method'   => ['nullable', 'in:' . implode(',', array_column(PaymentMethod::cases(), 'value'))],
            'payment_reference'=> ['nullable', 'string', 'max:255'],
            'payment_notes'    => ['nullable', 'string', 'max:1000'],
        ]);

        $user = auth()->user();

        // Blocca se ha già un abbonamento attivo o in attesa
        if ($user->activeSubscription()?->isAccessible()) {
            return back()->with('error', 'Hai già un abbonamento attivo.');
        }
        if ($user->pendingSubscription()) {
            return back()->with('error', 'Hai già una richiesta in attesa di approvazione.');
        }

        $plan = SubscriptionPlan::query()
            ->where('is_active', true)
            ->findOrFail($validated['plan_id']);

        // Il prezzo lo decide sempre il server. I codici valgono sull'abbonamento annuale.
        $code = null;
        $billing = $plan->billingFor($validated['billing'] ?? 'yearly');
        if (filled($validated['discount_code'] ?? null)) {
            $code = $codes->find($validated['discount_code']);
            if (! $code || $plan->priceFor('yearly') <= 0) {
                return back()->withInput()->with('error', __($code ? 'subscription.code_not_for_plan' : 'subscription.code_invalid'));
            }
            $billing = 'yearly';
        }
        $price = $plan->priceFor($billing);
        $due = $code ? DiscountCodes::discounted($price, $code->percent) : $price;

        $method = $due <= 0 ? PaymentMethod::Free->value : ($validated['payment_method'] ?? null);
        if ($method === null || ($due > 0 && $method === PaymentMethod::Free->value)) {
            return back()->withInput()->with('error', __('subscription.payment_method_missing'));
        }

        $subscription = MemberSubscription::create([
            'billing'           => $billing,
            'list_price'        => $price,
            'discount_percent'  => $code?->percent,
            'amount_due'        => $due,
            'discount_code_id'  => $code?->id,
            'user_id'           => $user->id,
            'plan_id'           => $plan->id,
            'status'            => SubscriptionStatus::Pending,
            'payment_method'    => $method,
            'payment_reference' => $validated['payment_reference'] ?? null,
            'payment_notes'     => $validated['payment_notes'] ?? null,
            'requested_at'      => now(),
        ]);
        Activity::tellAdmins(new ActivityNotification('subscription_new', ['member' => $user->name, 'plan' => $plan->name . ($code ? ' (-' . $code->percent . '%, ' . $code->code . ')' : '')], url('/admin/member-subscriptions'), null, '💳'));

        return redirect()->route('subscriptions.index')
            ->with('success', __($due <= 0 ? 'subscription.request_sent_free' : 'subscription.request_sent'));
    }

    /** Il membro annulla la propria richiesta pendente */
    public function cancel(MemberSubscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === auth()->id(), 403);
        abort_unless($subscription->status === SubscriptionStatus::Pending, 403);

        $subscription->update(['status' => SubscriptionStatus::Cancelled]);

        return redirect()->route('subscriptions.index')
            ->with('success', 'Richiesta annullata.');
    }
}
