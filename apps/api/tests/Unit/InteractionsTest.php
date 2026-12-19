<?php

use App\Domain\Content\ContentSchema;
use App\Domain\Content\Interactions;
use App\Domain\Content\MathsVerifier;

$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/core/src/interactions.fixtures.json'), true);

it('marks every shared fixture the same as the web and app', function (array $f) {
    $m = (new Interactions(new MathsVerifier))->mark($f['body'], $f['response']);
    expect($m['correct'])->toBe($f['expect']['correct'])
        ->and($m['partial'])->toEqualWithDelta((float) $f['expect']['partial'], 1e-6)
        ->and($m['misconception'] ?? null)->toBe($f['expect']['misconception'] ?? null);
})->with(array_map(fn ($f) => [$f], array_combine(array_column($fixtures, 'name'), $fixtures)));

it('never sends answers to the learner and never shows an order question already solved', function () {
    $i = new Interactions(new MathsVerifier);
    $order = ['interaction' => 'drag_drop', 'mode' => 'order', 'stem' => 'Order', 'solution' => ['x'], 'items' => [['id' => 'a', 'text' => '1'], ['id' => 'b', 'text' => '2'], ['id' => 'c', 'text' => '3']], 'correct_order' => ['a', 'b', 'c'], 'misconceptions' => ['reversed' => 'r']];
    foreach (range(1, 30) as $n) {
        $out = $i->forLearner($order, "seed-{$n}");
        expect($out)->not->toHaveKeys(['correct_order', 'solution', 'misconceptions'])
            ->and(array_column($out['items'], 'id'))->not->toBe(['a', 'b', 'c']);
    }
    expect($i->forLearner($order, 'same'))->toBe($i->forLearner($order, 'same'));
});

it('accepts every shared fixture body as valid content', function (array $f) {
    expect((new ContentSchema)->validate('practice_item', $f['body']))->toBe([]);
})->with(array_map(fn ($f) => [$f], array_combine(array_column($fixtures, 'name'), $fixtures)));

it('rejects broken question formats', function () {
    $schema = new ContentSchema;
    $base = ['stem' => 'Question here', 'solution' => ['Step one']];
    expect($schema->validate('practice_item', $base + ['interaction' => 'match', 'left' => [['id' => 'a', 'text' => 'x'], ['id' => 'b', 'text' => 'y']], 'right' => [['id' => 'c', 'text' => '1'], ['id' => 'd', 'text' => '2']], 'pairs' => ['a' => 'c', 'b' => 'c']]))
        ->toContain('“pairs” must match every left item to a different right item.')
        ->and($schema->validate('practice_item', $base + ['interaction' => 'fraction_bars', 'denominator' => 3, 'answer' => ['numerator' => 1, 'denominator' => 2]]))
        ->toContain('The answer cannot be shaded on a bar with that many parts.')
        ->and($schema->validate('practice_item', $base + ['interaction' => 'number_line', 'min' => 0, 'max' => 10, 'step' => 1, 'answer' => 12]))
        ->not->toBe([])
        ->and($schema->validate('practice_item', $base + ['interaction' => 'drag_drop', 'mode' => 'order', 'items' => [['id' => 'a', 'text' => '1'], ['id' => 'b', 'text' => '2']], 'correct_order' => ['a']]))
        ->toContain('“correct_order” must list every item once.')
        ->and($schema->validate('practice_item', $base + ['interaction' => 'video']))->not->toBe([]);
});
