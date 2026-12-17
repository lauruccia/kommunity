<?php

namespace App\Services;

use App\Enums\EventAttendanceStatus;
use App\Enums\ReferralStatus;
use App\Models\Event;
use App\Models\PlanetStar;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * "Condividi su LinkedIn" i successi (flag share_success).
 *
 * Tipi: referral (referenza confermata, per chi l'ha data o ricevuta), star (Stella del Pianeta),
 * event (evento a cui si è partecipato). Ogni successo ha una pagina pubblica con link firmato
 * (non indovinabile) e un'immagine 1200×627 col marchio Kommunity per l'anteprima su LinkedIn.
 * Della referenza non si mostrano mai cliente, descrizione o valore.
 */
class ShareSuccess
{
    public const TYPES = ['referral', 'star', 'event'];
    public const W = 1200;
    public const H = 627;

    public static function enabled(): bool
    {
        return Features::enabled('share_success');
    }

    public static function signature(string $type, int $id, int $userId): string
    {
        return substr(hash_hmac('sha256', "share|{$type}|{$id}|{$userId}", (string) config('app.key')), 0, 20);
    }

    public static function url(string $type, int $id, int $userId): string
    {
        return route('share.show', ['type' => $type, 'id' => $id, 'user' => $userId, 'sig' => self::signature($type, $id, $userId)]);
    }

    public static function imageUrl(string $type, int $id, int $userId): string
    {
        return route('share.image', ['type' => $type, 'id' => $id, 'user' => $userId, 'sig' => self::signature($type, $id, $userId)]);
    }

    /** Testo precompilato del post, con il link alla pagina del successo. */
    public static function linkedinUrl(string $type, int $id, int $userId): ?string
    {
        $data = (new self)->resolve($type, $id, $userId);
        if (! $data) {
            return null;
        }

        return 'https://www.linkedin.com/feed/?shareActive=true&text=' . rawurlencode($data['post'] . "\n\n" . self::url($type, $id, $userId));
    }

    /**
     * Dati del successo, oppure null se non esiste o non appartiene all'utente.
     *
     * @return array{name:string, headline:string, title:string, subtitle:string, post:string, emoji:string}|null
     */
    public function resolve(string $type, int $id, int $userId): ?array
    {
        $user = User::query()->find($userId);
        if (! $user) {
            return null;
        }
        $first = explode(' ', trim($user->name))[0];

        if ($type === 'referral') {
            $ref = Referral::query()->find($id);
            if (! $ref || ! in_array($userId, [(int) $ref->sender_id, (int) $ref->recipient_id], true)
                || ! in_array($ref->status, [ReferralStatus::Confirmed, ReferralStatus::ClientConfirmed, ReferralStatus::Won], true)) {
                return null;
            }
            $gave = (int) $ref->sender_id === $userId;

            return [
                'name' => $user->name,
                'emoji' => '🤝',
                'headline' => __($gave ? 'share.referral_gave_headline' : 'share.referral_got_headline'),
                'title' => __($gave ? 'share.referral_gave_title' : 'share.referral_got_title', ['name' => $first]),
                'subtitle' => __('share.referral_subtitle'),
                'post' => __($gave ? 'share.referral_gave_post' : 'share.referral_got_post'),
            ];
        }

        if ($type === 'star') {
            $star = PlanetStar::query()->with('chapter:id,name')->find($id);
            if (! $star || (int) $star->user_id !== $userId) {
                return null;
            }

            return [
                'name' => $user->name,
                'emoji' => '⭐',
                'headline' => __('kmatch_extra.star_name'),
                'title' => __('share.star_title', ['name' => $first, 'star' => __('kmatch_extra.star_name')]),
                'subtitle' => __('share.star_subtitle', ['planet' => $star->chapter?->name, 'month' => $star->monthLabel()]),
                'post' => __('share.star_post', ['star' => __('kmatch_extra.star_name'), 'planet' => $star->chapter?->name, 'month' => $star->monthLabel()]),
            ];
        }

        if ($type === 'event') {
            $event = Event::query()->find($id);
            if (! $event || ! $event->is_published || $event->status === 'cancelled' || $event->starts_at->isFuture()) {
                return null;
            }
            $attended = DB::table('event_registrations')->where('event_id', $id)->where('user_id', $userId)
                ->where(function ($q) {
                    $q->whereIn('status', EventAttendanceStatus::attendingValues());
                    if (\Illuminate\Support\Facades\Schema::hasColumn('event_registrations', 'checked_in_at')) {
                        $q->orWhereNotNull('checked_in_at');
                    }
                })->exists();
            if (! $attended) {
                return null;
            }

            return [
                'name' => $user->name,
                'emoji' => '📍',
                'headline' => __('share.event_headline'),
                'title' => $event->title,
                'subtitle' => __('share.event_subtitle', ['date' => $event->starts_at->translatedFormat('j F Y')]),
                'post' => __('share.event_post', ['title' => $event->title]),
            ];
        }

        return null;
    }

    /** PNG 1200×627 col marchio, salvato in storage/app/share-cards. Null se GD non è disponibile. */
    public function image(string $type, int $id, int $userId, array $data): ?string
    {
        $path = 'share-cards/' . $type . '-' . $id . '-' . $userId . '-' . app()->getLocale() . '-' . substr(md5(json_encode($data)), 0, 8) . '.png';
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return $disk->path($path);
        }
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagettftext')) {
            return null;
        }

        $bold = resource_path('fonts/DejaVuSans-Bold.ttf');
        $regular = resource_path('fonts/DejaVuSans.ttf');
        $img = imagecreatetruecolor(self::W, self::H);
        imagesavealpha($img, true);

        // Sfondo chiaro con fascia verde a sinistra e cerchio decorativo
        $bg = imagecolorallocate($img, 246, 247, 242);
        $ink = imagecolorallocate($img, 31, 45, 56);
        $muted = imagecolorallocate($img, 92, 110, 122);
        $green = imagecolorallocate($img, 91, 125, 75);
        $lime = imagecolorallocate($img, 139, 197, 63);
        $soft = imagecolorallocate($img, 230, 236, 224);
        imagefilledrectangle($img, 0, 0, self::W, self::H, $bg);
        imagefilledellipse($img, self::W - 120, 120, 520, 520, $soft);
        imagefilledrectangle($img, 0, 0, 18, self::H, $green);
        imagefilledrectangle($img, 18, 0, 26, self::H, $lime);

        // Marchio K in alto a destra
        $markFile = public_path('brand/kommunity-mark.png');
        if (is_file($markFile) && ($mark = @imagecreatefrompng($markFile))) {
            $mw = imagesx($mark);
            $mh = imagesy($mark);
            $h = 190;
            $w = (int) round($mw * $h / $mh);
            imagecopyresampled($img, $mark, self::W - $w - 90, 60, 0, 0, $w, $h, $mw, $mh);
            imagedestroy($mark);
        }

        $x = 90;
        imagettftext($img, 22, 0, $x, 110, $green, $bold, mb_strtoupper('K O M M U N I T Y'));
        imagettftext($img, 24, 0, $x, 175, $muted, $bold, mb_strtoupper($data['headline']));

        $y = 260;
        foreach ($this->wrap($data['title'], $bold, 50, self::W - $x - 330, 3) as $line) {
            imagettftext($img, 50, 0, $x, $y, $ink, $bold, $line);
            $y += 68;
        }
        $y += 10;
        foreach ($this->wrap($data['subtitle'], $regular, 26, self::W - $x - 120, 2) as $line) {
            imagettftext($img, 26, 0, $x, $y, $muted, $regular, $line);
            $y += 40;
        }

        imagefilledrectangle($img, $x, self::H - 112, $x + 70, self::H - 106, $lime);
        imagettftext($img, 28, 0, $x, self::H - 60, $ink, $bold, $data['name']);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'kommunity';
        $box = imagettfbbox(20, 0, $regular, $host);
        imagettftext($img, 20, 0, self::W - 90 - ($box[2] - $box[0]), self::H - 62, $muted, $regular, $host);

        $disk->makeDirectory('share-cards');
        imagepng($img, $disk->path($path), 6);
        imagedestroy($img);

        return $disk->path($path);
    }

    /** @return array<int,string> */
    private function wrap(string $text, string $font, int $size, int $maxWidth, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $try = $current === '' ? $word : $current . ' ' . $word;
            $box = imagettfbbox($size, 0, $font, $try);
            if (($box[2] - $box[0]) > $maxWidth && $current !== '') {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $try;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim(mb_substr($lines[$maxLines - 1], 0, max(1, mb_strlen($lines[$maxLines - 1]) - 1))) . '…';
        }

        return $lines;
    }
}
