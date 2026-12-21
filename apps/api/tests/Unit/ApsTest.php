<?php

use App\Domain\Universities\Aps;

it('maps percentages to NSC levels on the national bands', function () {
    expect(array_map(fn ($p) => Aps::level($p), [100, 80, 79, 70, 69, 60, 59, 50, 49, 40, 39, 30, 29, 0]))->toBe([7, 7, 6, 6, 5, 5, 4, 4, 3, 3, 2, 2, 1, 1]);
    expect(Aps::points(92, 'levels_with_90'))->toBe(8)->and(Aps::points(92, 'levels'))->toBe(7)->and(Aps::points(92, 'percent'))->toBe(92);
});

$marks = ['EN_HL' => 72, 'ZU_FAL' => 81, 'MATH' => 64, 'PHYS_SCI' => 58, 'LIFE_SCI' => 91, 'GEOGRAPHY' => 45, 'ACCOUNTING' => 30, 'LO' => 85];

it('counts the best subjects and handles Life Orientation per the university rule', function () use ($marks) {
    // Best 6 of 7 (Accounting 2 drops out): 6 + 7 + 5 + 4 + 7 + 3 = 32
    expect(Aps::score($marks, ['subjects' => 6, 'life_orientation' => 'exclude', 'scale' => 'levels']))->toMatchArray(['aps' => 32, 'complete' => true]);
    expect(Aps::score($marks, ['subjects' => 6, 'life_orientation' => 'include', 'scale' => 'levels'])['aps'])->toBe(39);
    expect(Aps::score($marks, ['subjects' => 6, 'life_orientation' => 'half', 'scale' => 'levels'])['aps'])->toBe(35);
    // 90%+ earns 8: Life Sciences 91
    expect(Aps::score($marks, ['subjects' => 6, 'life_orientation' => 'exclude', 'scale' => 'levels_with_90'])['aps'])->toBe(33);
    expect(Aps::score($marks, ['subjects' => 6, 'life_orientation' => 'exclude', 'scale' => 'percent'])['aps'])->toBe(72 + 81 + 64 + 58 + 91 + 45);
    expect(Aps::score(['MATH' => 70], ['subjects' => 6, 'life_orientation' => 'exclude', 'scale' => 'levels'])['complete'])->toBeFalse();
});

it('says what is missing for a programme, with one-of groups and Maths Literacy', function () use ($marks) {
    $req = [[['code' => 'MATH', 'name' => 'Mathematics', 'min_level' => 5], ['code' => 'TECH_MATH', 'name' => 'Technical Mathematics', 'min_level' => 5]], [['code' => 'PHYS_SCI', 'name' => 'Physical Sciences', 'min_level' => 5]]];
    $c = Aps::check($marks, 32, 30, null, $req);
    expect($c['status'])->toBe('close')->and($c['missing'])->toBe([['subjects' => ['Physical Sciences'], 'need' => 5, 'have' => 4]]);
    expect(Aps::check(['PHYS_SCI' => 65] + $marks, 32, 30, null, $req)['status'])->toBe('meets');
    expect(Aps::check($marks, 32, 34, null, [])['status'])->toBe('close')->and(Aps::check($marks, 32, 36, null, [])['status'])->toBe('not_yet');
    // A Maths Literacy learner is held to the Maths Literacy APS, and fails a Mathematics requirement.
    $lit = ['MATH_LIT' => 80] + array_diff_key($marks, ['MATH' => 1]);
    expect(Aps::check($lit, 30, 28, 32, [])['aps_needed'])->toBe(32);
    expect(Aps::check($lit, 40, 28, null, $req)['missing'][0])->toBe(['subjects' => ['Mathematics', 'Technical Mathematics'], 'need' => 5, 'have' => null]);
});
