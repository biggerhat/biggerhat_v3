<?php

use App\Enums\ReleaseStatusEnum;

it('only moves forward: Beta to Spoiler or Released, Spoiler to Released', function () {
    expect(ReleaseStatusEnum::Beta->allowedTransitions())->toBe([ReleaseStatusEnum::Spoiler, ReleaseStatusEnum::Released]);
    expect(ReleaseStatusEnum::Spoiler->allowedTransitions())->toBe([ReleaseStatusEnum::Released]);
    expect(ReleaseStatusEnum::Released->allowedTransitions())->toBe([]);
});

it('checks every transition pair', function (ReleaseStatusEnum $from, ReleaseStatusEnum $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with([
    'beta to spoiler' => [ReleaseStatusEnum::Beta, ReleaseStatusEnum::Spoiler, true],
    'beta to released' => [ReleaseStatusEnum::Beta, ReleaseStatusEnum::Released, true],
    'spoiler to released' => [ReleaseStatusEnum::Spoiler, ReleaseStatusEnum::Released, true],
    'spoiler to beta' => [ReleaseStatusEnum::Spoiler, ReleaseStatusEnum::Beta, false],
    'released to spoiler' => [ReleaseStatusEnum::Released, ReleaseStatusEnum::Spoiler, false],
    'released to beta' => [ReleaseStatusEnum::Released, ReleaseStatusEnum::Beta, false],
    'beta to beta' => [ReleaseStatusEnum::Beta, ReleaseStatusEnum::Beta, false],
    'spoiler to spoiler' => [ReleaseStatusEnum::Spoiler, ReleaseStatusEnum::Spoiler, false],
    'released to released' => [ReleaseStatusEnum::Released, ReleaseStatusEnum::Released, false],
]);

it('allows withdrawing only from Released to Beta', function () {
    expect(ReleaseStatusEnum::Released->canWithdrawTo(ReleaseStatusEnum::Beta))->toBeTrue();
    expect(ReleaseStatusEnum::Released->canWithdrawTo(ReleaseStatusEnum::Spoiler))->toBeFalse();
    expect(ReleaseStatusEnum::Spoiler->canWithdrawTo(ReleaseStatusEnum::Beta))->toBeFalse();
    expect(ReleaseStatusEnum::Beta->canWithdrawTo(ReleaseStatusEnum::Beta))->toBeFalse();
});

it('ranks Beta below Spoiler below Released', function () {
    expect(ReleaseStatusEnum::Beta->rank())->toBeLessThan(ReleaseStatusEnum::Spoiler->rank());
    expect(ReleaseStatusEnum::Spoiler->rank())->toBeLessThan(ReleaseStatusEnum::Released->rank());
});

it('finds the least released of a set', function () {
    expect(ReleaseStatusEnum::leastReleased([]))->toBe(ReleaseStatusEnum::Released);
    expect(ReleaseStatusEnum::leastReleased([ReleaseStatusEnum::Released, ReleaseStatusEnum::Spoiler]))->toBe(ReleaseStatusEnum::Spoiler);
    expect(ReleaseStatusEnum::leastReleased(['released', 'beta', 'spoiler']))->toBe(ReleaseStatusEnum::Beta);
});

it('flags and restricts the right statuses', function () {
    expect(ReleaseStatusEnum::Released->isFlagged())->toBeFalse();
    expect(ReleaseStatusEnum::Spoiler->isFlagged())->toBeTrue();
    expect(ReleaseStatusEnum::Spoiler->isRestricted())->toBeFalse();
    expect(ReleaseStatusEnum::Beta->isRestricted())->toBeTrue();
});
