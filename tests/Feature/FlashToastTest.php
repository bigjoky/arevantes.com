<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FlashToastTest extends TestCase
{
    use RefreshDatabase;

    private const TOAST = ['type' => 'success', 'message' => 'Guardado.'];

    private const SECOND_TOAST = ['type' => 'error', 'message' => 'No disponible.'];

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->prefix('_flash-toast')->group(function (): void {
            Route::get('page', fn () => Inertia::render('dashboard'));
            Route::get('hop', fn () => redirect('_flash-toast/page'));
            Route::get('session-hop', fn () => redirect('_flash-toast/page')->with('toast', self::SECOND_TOAST));
            Route::get('inertia-hop', function () {
                Inertia::flash('toast', self::SECOND_TOAST);

                return redirect('_flash-toast/page');
            });
            Route::post('session', fn () => redirect(request('to', '_flash-toast/page'))->with('toast', self::TOAST));
            Route::post('inertia', function () {
                Inertia::flash('toast', self::TOAST);

                return redirect(request('to', '_flash-toast/page'));
            });
            Route::post('message/{key}', fn (string $key) => redirect(request('to', '_flash-toast/page'))->with($key, 'Texto simple.'));
            Route::post('toast-and-success', fn () => redirect('_flash-toast/page')->with('toast', self::SECOND_TOAST)->with('success', 'Texto simple.'));
            Route::post('session-with-data', function () {
                Inertia::flash('highlight', 7);

                return redirect('_flash-toast/page')->with('toast', self::TOAST);
            });
        });
    }

    /** @return array<string, array{string}> */
    public static function mechanisms(): array
    {
        return ['session with()' => ['session'], 'Inertia::flash()' => ['inertia']];
    }

    #[DataProvider('mechanisms')]
    public function test_toast_reaches_the_next_page_exactly_once(string $mechanism): void
    {
        $this->post("_flash-toast/{$mechanism}")->assertRedirect('_flash-toast/page');

        $this->assertPageToast(self::TOAST);
        $this->assertPageHasNoToast();
    }

    #[DataProvider('mechanisms')]
    public function test_toast_survives_chained_redirects(string $mechanism): void
    {
        $this->post("_flash-toast/{$mechanism}", ['to' => '_flash-toast/hop'])->assertRedirect('_flash-toast/hop');
        $this->get('_flash-toast/hop')->assertRedirect('_flash-toast/page');

        $this->assertPageToast(self::TOAST);
        $this->assertPageHasNoToast();
    }

    #[DataProvider('mechanisms')]
    public function test_latest_toast_wins_in_chained_redirects(string $mechanism): void
    {
        foreach (['session-hop', 'inertia-hop'] as $hop) {
            $this->post("_flash-toast/{$mechanism}", ['to' => "_flash-toast/{$hop}"]);
            $this->get("_flash-toast/{$hop}")->assertRedirect('_flash-toast/page');

            $this->assertPageToast(self::SECOND_TOAST);
            $this->assertPageHasNoToast();
        }
    }

    public function test_session_toast_stays_in_the_session_and_keeps_other_flash_data(): void
    {
        $this->post('_flash-toast/session-with-data')
            ->assertSessionHas('toast', self::TOAST)
            ->assertInertiaFlash('toast', self::TOAST);

        $this->get('_flash-toast/page')->assertInertia(fn (AssertableInertia $page) => $page
            ->hasFlash('toast', self::TOAST)
            ->hasFlash('highlight', 7));
    }

    public function test_plain_success_and_error_messages_become_toasts(): void
    {
        foreach (['success', 'error'] as $key) {
            $this->post("_flash-toast/message/{$key}", ['to' => '_flash-toast/hop'])
                ->assertSessionHas($key, 'Texto simple.');
            $this->get('_flash-toast/hop')->assertRedirect('_flash-toast/page');

            $this->assertPageToast(['type' => $key, 'message' => 'Texto simple.']);
            $this->assertPageHasNoToast();
        }
    }

    public function test_explicit_toast_takes_precedence_over_plain_messages(): void
    {
        $this->post('_flash-toast/toast-and-success');

        $this->assertPageToast(self::SECOND_TOAST);
        $this->assertPageHasNoToast();
    }

    /** @param array{type: string, message: string} $toast */
    private function assertPageToast(array $toast): void
    {
        $this->get('_flash-toast/page')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->hasFlash('toast', $toast));
    }

    private function assertPageHasNoToast(): void
    {
        $this->get('_flash-toast/page')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->missingFlash('toast'));
    }
}
