<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Lum AI retention (Sprint 5C): photos go within the hour unless saved; conversations after 12 months. */
final class LumPrune extends Command
{
    protected $signature = 'lum:prune';

    protected $description = 'Delete unsaved Lum AI photos and conversations older than 12 months';

    public function handle(): int
    {
        $photos = 0;
        AiMessage::query()->whereNotNull('image_path')->where('created_at', '<', now()->subHour())
            ->whereHas('conversation', fn ($q) => $q->where('saved', false))
            ->chunkById(200, function ($messages) use (&$photos): void {
                foreach ($messages as $m) {
                    Storage::disk('local')->delete((string) $m->image_path);
                    $m->update(['image_path' => null]);
                    $photos++;
                }
            });
        $old = AiConversation::query()->where('last_message_at', '<', now()->subMonths(12))->get();
        foreach ($old as $c) {
            foreach ($c->messages()->whereNotNull('image_path')->pluck('image_path') as $path) {
                Storage::disk('local')->delete((string) $path);
            }
            $c->delete();
        }
        $this->info("Removed {$photos} photos and {$old->count()} old conversations.");

        return self::SUCCESS;
    }
}
