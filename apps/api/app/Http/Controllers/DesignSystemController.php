<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Learners\AgeWorld;
use Inertia\Inertia;
use Inertia\Response;

final class DesignSystemController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('DesignSystem', [
            'app' => ['name' => 'Lumora', 'version' => (string) config('lumora.version'), 'environment' => (string) config('app.env')],
            'worldBands' => array_map(fn (AgeWorld $w): array => $w->toArray(), AgeWorld::cases()),
        ]);
    }
}
