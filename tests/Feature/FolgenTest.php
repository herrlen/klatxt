<?php

declare(strict_types=1);

use App\Actions\DeleteUserAccount;
use App\Actions\ExportUserData;
use App\Actions\FollowUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Folgen und Entfolgen - und die Grenzen, die A3 seit dem 8. August 2026
 * darum zieht.
 *
 * Die Verbotstests sind hier die wichtigeren. Dass ein Knopf funktioniert,
 * faellt beim ersten Klick auf; dass sich eine Followerzahl eingeschlichen
 * hat, faellt erst auf, wenn sie jemand sortiert.
 */
it('folgt und entfolgt ueber zwei formulare', function (): void {
    $ich = User::factory()->create();
    $andere = User::factory()->create(['pseudonym' => 'nordwand']);

    $this->actingAs($ich)
        ->post(route('follows.store', $andere))
        ->assertRedirect(route('profiles.show', $andere))
        // Keine Meldung: die Rueckmeldung ist der Knopf, der danach anders
        // heisst. Ein Kasten daneben sagte dasselbe ein zweites Mal.
        ->assertSessionMissing('status');

    expect(app(FollowUser::class)->follows($ich, $andere))->toBeTrue();

    $this->actingAs($ich)
        ->delete(route('follows.destroy', $andere))
        ->assertRedirect(route('profiles.show', $andere));

    expect(app(FollowUser::class)->follows($ich, $andere))->toBeFalse();
});

it('zaehlt zweimaliges folgen nicht doppelt', function (): void {
    $ich = User::factory()->create();
    $andere = User::factory()->create();

    $this->actingAs($ich)->post(route('follows.store', $andere));
    $this->actingAs($ich)->post(route('follows.store', $andere));

    expect(DB::table('follows')->count())->toBe(1);
});

it('laesst niemanden sich selbst folgen', function (): void {
    $ich = User::factory()->create();

    expect(fn () => app(FollowUser::class)->follow($ich, $ich))
        ->toThrow(InvalidArgumentException::class);

    expect(DB::table('follows')->count())->toBe(0);
});

it('schickt keine benachrichtigung an das gefolgte konto', function (): void {
    Notification::fake();

    $ich = User::factory()->create();
    $andere = User::factory()->create();

    $this->actingAs($ich)->post(route('follows.store', $andere));

    // A3 zieht die Grenze genau hier: folgen ja, davon erfahren nein. Eine
    // Benachrichtigung waere der erste Schritt zu einer Reichweitenanzeige.
    Notification::assertNothingSent();
});

it('laesst gaeste und gesperrte konten nicht folgen', function (): void {
    $andere = User::factory()->create();

    $this->post(route('follows.store', $andere))->assertRedirect(route('login'));

    $gesperrt = User::factory()->create([
        'suspended_at' => now(),
        'suspension_reason' => 'wiederholte beleidigungen trotz verwarnung.',
    ]);

    $this->actingAs($gesperrt)
        ->post(route('follows.store', $andere))
        ->assertRedirect(route('suspended'));

    expect(DB::table('follows')->count())->toBe(0);
});

it('nimmt die beziehung mit der kontoloeschung mit', function (): void {
    $ich = User::factory()->create();
    $andere = User::factory()->create();

    app(FollowUser::class)->follow($ich, $andere);
    app(FollowUser::class)->follow($andere, $ich);

    expect(DB::table('follows')->count())->toBe(2);

    app(DeleteUserAccount::class)($ich->fresh());

    // Beide Richtungen, nicht nur die eigenen Abos.
    expect(DB::table('follows')->count())->toBe(0);
});

it('exportiert die eigenen abos, aber nicht die fremden', function (): void {
    $ich = User::factory()->create();
    $andere = User::factory()->create(['pseudonym' => 'nordwand']);
    $dritte = User::factory()->create(['pseudonym' => 'seitenblick']);

    app(FollowUser::class)->follow($ich, $andere);
    app(FollowUser::class)->follow($dritte, $ich);

    $export = app(ExportUserData::class)($ich);

    expect($export['ich_folge'])->toBe(['nordwand']);

    // Wer mir folgt, ist eine Angabe ueber die andere Person - Art. 15
    // Abs. 4 DSGVO haelt die Rechte anderer ausdruecklich offen.
    expect(json_encode($export))->not->toContain('seitenblick');
});
