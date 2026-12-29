<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\MemberSubscription;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Activation;
use App\Services\DiscountCodes;
use App\Services\ProfileEssentials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Abbonamento in una pagina sola: codice sconto oppure pagamento. Le regole sono in App\Services\Activation. */
class SubscriptionController extends Controller
{
    private const METHODS = [PaymentMethod::BankTransfer, PaymentMethod::Paypal, PaymentMethod::Card];

    public function __construct(private readonly Activation $activation, private readonly DiscountCodes $codes) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $active = $user->activeSubscription();
        $options = $this->activation->options();
        $pending = $user->pendingSubscription();
        abort_if($options->isEmpty() && ! $active, 404);

        return view('subscriptions.index', [
            'active' => $active?->isAccessible() ? $active : null,
            'pending' => $pending,
            'options' => $options,
            'selected' => $options->get($request->string('piano')->toString())
                ?? $options->get($pending?->plan_id . '-' . $pending?->billing)
                ?? $options->first(),
            'needed' => $this->activation->needed($user),
            'methods' => self::METHODS,
            'paymentInfo' => SiteSetting::get(Activation::PAYMENT_INFO),
            'code' => old('discount_code', $request->string('codice')->limit(60, '')->toString()),
            'profileMissing' => ! $user->memberProfile?->onboarding_completed,
        ]);
    }

    /** Link mandato con il codice: chi è iscritto va all'abbonamento, chi non lo è alla registrazione su invito */
    public function open(Request $request, string $code): RedirectResponse
    {
        $discount = $this->codes->find($code);
        $target = route('subscriptions.index', $discount ? ['codice' => $discount->code] : []);

        if ($request->user()) {
            return $discount ? redirect($target) : redirect($target)->with('error', __('subscription.code_invalid'));
        }

        $register = $this->codes->registerUrl($discount, $request->string('da')->toString(), $request->string('pianeta')->toString());
        if (! $register) {
            return redirect()->route('login')->with('error', __('subscription.link_invalid'));
        }

        // Per chi dalla registrazione passa ad "Hai già un account?"
        $request->session()->put(['discount_code' => $discount?->code, 'url.intended' => $target]);

        return $discount ? redirect($register) : redirect($register)->with('error', __('subscription.link_code_expired'));
    }

    /** Il membro inserisce il codice sconto */
    public function applyCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['discount_code' => ['required', 'string', 'max:60'], 'plan_id' => ['nullable', 'integer']]);
        $user = $request->user();
        if ($user->hasActiveSubscription()) {
            return $this->back('error', 'already_active_err');
        }

        $code = $this->codes->find($data['discount_code']);
        if (! $code) {
            return back()->withInput()->with('error', __('subscription.code_invalid'));
        }

        $subscription = $this->activation->applyCode($user, $code, isset($data['plan_id']) ? (int) $data['plan_id'] : null);

        return match (true) {
            ! $subscription => back()->with('error', __('subscription.code_not_for_plan')),
            $subscription->isAccessible() => $this->activated($user),
            default => $this->back('success', 'code_applied', ['percent' => $code->percent, 'price' => DiscountCodes::money((float) $subscription->amount_due)]),
        };
    }

    /** Il membro comunica di aver pagato */
    public function request(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plan_id'           => ['required', 'integer'],
            'billing'           => ['nullable', 'in:monthly,yearly'],
            'payment_method'    => ['required', Rule::in(array_column(self::METHODS, 'value'))],
            'payment_reference' => ['nullable', 'string', 'max:255'],
        ], ['payment_method.*' => __('subscription.payment_method_missing')]);

        $user = $request->user();
        if ($user->hasActiveSubscription()) {
            return $this->back('error', 'already_active_err');
        }
        if ($user->pendingSubscription()?->payment_method) {
            return $this->back('error', 'already_pending_err');
        }

        $options = $this->activation->options();
        $option = $options->get($data['plan_id'] . '-' . ($data['billing'] ?? 'yearly')) ?? $options->first(fn (array $o) => $o['plan']->id === (int) $data['plan_id']);
        abort_unless($option, 404);

        $this->activation->declarePayment($user, $option['plan'], $option['billing'], PaymentMethod::from($data['payment_method']), $data['payment_reference'] ?? null);

        return $this->back('success', 'request_sent');
    }

    /** Il membro annulla la propria richiesta pendente */
    public function cancel(MemberSubscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === auth()->id(), 403);
        abort_unless($subscription->status === SubscriptionStatus::Pending, 403);

        $subscription->update(['status' => SubscriptionStatus::Cancelled]);

        return $this->back('success', 'request_cancelled');
    }

    /** Account attivo: si prosegue con il profilo, se manca qualcosa, altrimenti si entra. */
    private function activated(User $user): RedirectResponse
    {
        return redirect()->to($user->memberProfile()->value('onboarding_completed') ? route('dashboard') : ProfileEssentials::urlFor($user))
            ->with('success', __('subscription.activated'));
    }

    private function back(string $type, string $key, array $params = []): RedirectResponse
    {
        return redirect()->route('subscriptions.index')->with($type, __('subscription.' . $key, $params));
    }
}
