<?php

namespace Tests\Admin\Controllers;

use Arbory\Base\Admin\Widgets\Breadcrumbs;
use Arbory\Base\Http\Controllers\Admin\TranslationsController;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Mockery;
use Orchestra\Testbench\TestCase;
use Waavi\Translation\Models\Language;
use Waavi\Translation\Repositories\LanguageRepository;
use Waavi\Translation\Repositories\TranslationRepository;

/**
 * @covers \Arbory\Base\Http\Controllers\Admin\TranslationsController
 */
final class TranslationsControllerTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        View::addNamespace('arbory', __DIR__.'/../../../resources/views');
        Route::get('dashboard')->name('admin.dashboard.index');
        Route::get('edit/{namespace}/{group}/{item}')->name('admin.translations.edit.locales');

        Schema::create('translator_translations', function ($table) {
            $table->increments('id');
            $table->string('locale', 10);
            $table->string('namespace', 150)->default('*');
            $table->string('group', 150);
            $table->string('item', 150);
            $table->text('text');
            $table->boolean('unstable')->default(false);
            $table->boolean('locked')->default(false);
            $table->unique(['locale', 'namespace', 'group', 'item']);
        });
    }

    public function test_index_keeps_same_key_in_different_namespaces_apart(): void
    {
        DB::table('translator_translations')->insert([
            ['locale' => 'en', 'namespace' => '*', 'group' => 'fields', 'item' => 'name', 'text' => 'App name'],
            ['locale' => 'lv', 'namespace' => '*', 'group' => 'fields', 'item' => 'name', 'text' => 'App name lv'],
            ['locale' => 'en', 'namespace' => 'arbory', 'group' => 'fields', 'item' => 'name', 'text' => 'Arbory name'],
        ]);

        $rows = $this->indexRows()->sortBy('namespace')->values();

        $this->assertSame(
            [
                ['*', 'App name', 'App name lv'],
                ['arbory', 'Arbory name', null],
            ],
            $rows->map(fn ($row) => [$row->namespace, $row->en_text, $row->lv_text])->all()
        );
    }

    private function indexRows(): Collection
    {
        $languages = collect(['en', 'lv'])->map(fn ($locale) => new Language(['locale' => $locale]));

        $languageRepository = Mockery::mock(LanguageRepository::class);
        $languageRepository->shouldReceive('all')->andReturn($languages);

        $controller = new class(Mockery::mock(TranslationRepository::class), $languageRepository) extends TranslationsController
        {
            protected function getIndexBreadcrumbs(): Breadcrumbs
            {
                return new Breadcrumbs;
            }
        };

        $view = $controller->index(Request::create('/'));

        return collect($view->getData()['translations']->items());
    }
}
