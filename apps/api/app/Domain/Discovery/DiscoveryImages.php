<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Content\Moderation;
use App\Models\DiscoveryActivity;
use App\Models\DiscoveryImage;
use App\Models\DiscoveryItem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Pictures for discovery activities (Sprint 7B, S7-5), made and checked
 * automatically:
 *
 * - Sunny Clay: a picture for every answer; Sunrise Trail: one per question;
 *   The Studio stays text-only (low data).
 * - People in pictures rotate through skin tones, girls and boys and, about
 *   one in six, a child with a disability, choosing whatever the library has
 *   least of, so the library stays balanced.
 * - Each picture is checked by an AI model that can see it (safe, no words,
 *   matches the answer). Until an image provider is connected, activities
 *   use the built-in illustrations (emoji) instead.
 */
final class DiscoveryImages
{
    public const SKIN = ['dark', 'medium-dark', 'medium', 'light'];

    public const GENDER = ['girl', 'boy'];

    private const SETTING_TEXT = [
        'township' => 'a lively South African township street with colourful houses',
        'rural' => 'a South African village with hills and a small farm',
        'city' => 'a South African city with tall buildings and a taxi rank',
        'coastal' => 'a South African seaside town with a beach and boats',
    ];

    public function __construct(private readonly ImageGenerator $generator, private readonly AiGateway $ai, private readonly Moderation $moderation) {}

    public function available(): bool
    {
        return $this->generator->provider() !== null;
    }

    /** @return int pictures made */
    public function illustrate(DiscoveryActivity $activity): int
    {
        if (! $this->available() || $activity->world === 'future') {
            return 0;
        }
        $made = 0;
        $activity->load('items.options'); // fresh: never redo pictures already made
        foreach ($activity->items as $item) {
            if ($activity->world === 'rising') {
                if ($item->discovery_image_id === null && ($image = $this->make((string) $item->prompt['en'], $activity)) !== null) {
                    $item->update(['discovery_image_id' => $image->id]);
                    $made++;
                }

                continue;
            }
            foreach ($item->options as $option) {
                if ($option->discovery_image_id === null && ($image = $this->make((string) $option->label['en'], $activity, $item)) !== null) {
                    $option->update(['discovery_image_id' => $image->id]);
                    $made++;
                }
            }
        }

        return $made;
    }

    private function make(string $subject, DiscoveryActivity $activity, ?DiscoveryItem $item = null): ?DiscoveryImage
    {
        $people = $this->nextPeople();
        $setting = $activity->setting ?? 'township';
        $person = trim("a {$people['skin']}-skinned {$people['gender']}".($people['disability'] !== '' ? " {$people['disability']}" : ''));
        $prompt = 'Warm, friendly clay-style illustration for a South African children’s learning app. '
            ."Show {$person} and: {$subject}. "
            .($item !== null ? 'The question was: '.mb_substr((string) $item->prompt['en'], 0, 120).'. ' : '')
            .'Setting: '.(self::SETTING_TEXT[$setting] ?? self::SETTING_TEXT['township']).'. '
            .'No words, letters or numbers anywhere in the picture. Simple background, bright soft colours, kind and safe for young children.';
        if (! $this->moderation->check($prompt)['pass']) {
            return null;
        }

        try {
            $picture = $this->generator->generate($prompt);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        $check = $this->check($picture, $subject);
        $ext = $picture['mime'] === 'image/webp' ? 'webp' : ($picture['mime'] === 'image/jpeg' ? 'jpg' : 'png');
        $image = DiscoveryImage::create([
            'path' => '', 'prompt' => mb_substr($prompt, 0, 600),
            'tags' => ['area' => $activity->focus ?? '', 'world' => $activity->world, 'setting' => $setting] + $people,
            'provider' => $picture['provider'].':'.$picture['model'], 'licence' => 'Generated for Lumora (provider terms: commercial use permitted)',
            'status' => $check['pass'] ? 'active' : 'rejected', 'checks' => $check,
        ]);
        $path = "discovery/{$image->uuid}.{$ext}";
        Storage::disk('public')->put($path, $picture['bytes']);
        $image->update(['path' => $path]);

        return $check['pass'] ? $image : null;
    }

    /**
     * Whoever the library has least of (balance across skin tone, gender
     * and disability).
     *
     * @return array{skin: string, gender: string, disability: string}
     */
    private function nextPeople(): array
    {
        $counts = [];
        foreach (DiscoveryImage::query()->where('status', 'active')->get(['tags']) as $img) {
            $key = ($img->tags['skin'] ?? '').'|'.($img->tags['gender'] ?? '');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $best = null;
        foreach (self::SKIN as $skin) {
            foreach (self::GENDER as $gender) {
                $n = $counts["{$skin}|{$gender}"] ?? 0;
                if ($best === null || $n < $best[2]) {
                    $best = [$skin, $gender, $n];
                }
            }
        }
        $total = array_sum($counts);
        $withDisability = DiscoveryImage::query()->where('status', 'active')->where('tags->disability', '!=', '')->count();
        $disability = $total > 0 && $withDisability * 6 < $total ? (['using a wheelchair', 'wearing glasses', 'with a hearing aid'][$total % 3]) : '';

        [$skin, $gender] = $best;

        return ['skin' => $skin, 'gender' => $gender, 'disability' => $disability];
    }

    /**
     * An AI model that can see the picture checks it. With no AI connected,
     * the provider's own safety filters are relied on.
     *
     * @param  array{bytes: string, mime: string, provider: string, model: string}  $picture
     * @return array{pass: bool, method: string, problems?: list<string>}
     */
    private function check(array $picture, string $subject): array
    {
        if (! $this->ai->available()) {
            return ['pass' => true, 'method' => 'provider_filters'];
        }
        try {
            $r = $this->ai->complete(new AiRequest('content_review',
                'You check pictures for a South African children’s learning app. Reply only with JSON: {"safe": bool, "has_words": bool, "matches": bool, "problems": [string]}.',
                [['role' => 'user', 'content' => "Is this picture safe and kind for children aged 1–13, free of any written words, and does it show: {$subject}?"]],
                [['mime' => $picture['mime'], 'data' => base64_encode($picture['bytes'])]], maxTokens: 300, json: true));
            $j = $r->json();
        } catch (Throwable $e) {
            report($e);

            return ['pass' => false, 'method' => 'ai_vision', 'problems' => ['The check could not run.']];
        }
        $pass = ($j['safe'] ?? false) === true && ($j['has_words'] ?? true) === false && ($j['matches'] ?? false) === true;

        return ['pass' => $pass, 'method' => 'ai_vision:'.$r->model, 'problems' => array_values(array_map('strval', array_filter((array) ($j['problems'] ?? []), 'is_scalar')))];
    }
}
