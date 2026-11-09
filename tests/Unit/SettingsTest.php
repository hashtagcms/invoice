<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Contracts\SettingsStore;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Settings\DatabaseSettingsStore;
use HashtagCms\Invoice\Settings\InvoiceSettings;
use HashtagCms\Invoice\Settings\NullSettingsStore;
use HashtagCms\Invoice\Tests\TestCase;
use Illuminate\Support\Facades\Schema;

class SettingsTest extends TestCase
{
    private function settings(): InvoiceSettings
    {
        return $this->app->make(InvoiceSettings::class);
    }

    public function test_config_values_are_the_base(): void
    {
        $settings = $this->settings()->resolve();

        $this->assertSame('INV', $settings['serial']['series']);
        $this->assertSame('USD', $settings['currency']['default']);
        $this->assertArrayNotHasKey('profiles', $settings);
    }

    public function test_saved_values_override_config_per_site(): void
    {
        $this->settings()->save(1, ['serial.prefix' => 'ACME-', 'currency.default' => 'EUR', 'seller.address' => ['Only line']]);

        $site1 = $this->settings()->resolve(null, 1);
        $site2 = $this->settings()->resolve(null, 2);

        $this->assertSame('ACME-', $site1['serial']['prefix']);
        $this->assertSame('EUR', $site1['currency']['default']);
        $this->assertSame(['Only line'], $site1['seller']['address']); // list replaced, not merged by index
        $this->assertSame('', $site2['serial']['prefix']);
        $this->assertSame('USD', $site2['currency']['default']);
    }

    public function test_profile_wins_over_saved_values(): void
    {
        $this->settings()->save(1, ['serial.series' => 'SAVED']);

        $this->assertSame('SAVED', $this->settings()->resolve('invoice', 1)['serial']['series']);
        $this->assertSame('QTN', $this->settings()->resolve('quotation', 1)['serial']['series']);
        $this->assertSame('Quotation', $this->settings()->resolve('quotation', 1)['labels']['title']);
    }

    public function test_unknown_profile_is_rejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('nope');
        $this->settings()->resolve('nope');
    }

    public function test_default_profile_may_be_missing_from_the_list(): void
    {
        $this->reconfigure(['default_profile' => 'main', 'profiles' => []]);

        $this->assertSame('INV', $this->settings()->resolve()['serial']['series']);
    }

    public function test_only_editable_keys_can_be_saved(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->settings()->save(1, ['pdf.drivers.dompdf.class' => 'Evil']);
    }

    public function test_null_removes_an_override(): void
    {
        $this->settings()->save(1, ['serial.prefix' => 'X-']);
        $this->assertSame('X-', $this->settings()->resolve(null, 1)['serial']['prefix']);

        $this->settings()->save(1, ['serial.prefix' => null]);
        $this->assertSame('', $this->settings()->resolve(null, 1)['serial']['prefix']);
        $this->assertSame([], $this->settings()->overrides(1));
    }

    public function test_values_round_trip_with_types(): void
    {
        $this->settings()->save(1, [
            'calculation.compound_taxes' => true,
            'defaults.due_days' => 30,
            'formats.date' => 'd/m/Y',
            'seller.name' => 'Zoë & Co "quoted"',
        ]);

        $saved = $this->settings()->overrides(1);

        $this->assertTrue($saved['calculation']['compound_taxes']);
        $this->assertSame(30, $saved['defaults']['due_days']);
        $this->assertSame('Zoë & Co "quoted"', $saved['seller']['name']);
    }

    public function test_saving_refreshes_the_cache(): void
    {
        $this->assertSame('', $this->settings()->resolve(null, 1)['serial']['prefix']);
        $this->settings()->save(1, ['serial.prefix' => 'N-']);
        $this->assertSame('N-', $this->settings()->resolve(null, 1)['serial']['prefix']);
    }

    public function test_a_failed_save_stores_nothing(): void
    {
        try {
            $this->settings()->save(1, ['serial.prefix' => 'OK-', 'not.editable' => 'x']);
            $this->fail('Expected an exception');
        } catch (InvalidConfigurationException) {
            $this->assertSame([], $this->settings()->overrides(1));
        }
    }

    public function test_reading_without_the_table_means_no_overrides(): void
    {
        Schema::drop('invoice_settings');
        $this->settings()->flush();

        $this->assertSame('INV', $this->settings()->resolve()['serial']['series']);
    }

    public function test_none_store_ignores_everything(): void
    {
        $store = new NullSettingsStore();
        $store->put(1, ['a' => 1]);
        $store->forget(1, 'a');

        $this->assertSame([], $store->all(1));
    }

    public function test_none_store_can_be_selected_in_config(): void
    {
        $this->reconfigure(['settings' => ['store' => 'none', 'editable' => ['serial.prefix']]]);

        $this->assertInstanceOf(NullSettingsStore::class, $this->app->make(SettingsStore::class));
    }

    public function test_unknown_store_is_rejected(): void
    {
        $this->reconfigure(['settings' => ['store' => 'carrier-pigeon']]);

        $this->expectException(InvalidConfigurationException::class);
        $this->app->make(SettingsStore::class);
    }

    public function test_database_store_directly(): void
    {
        $store = new DatabaseSettingsStore($this->app->make('db'), null, 'invoice_settings');
        $store->put(3, ['a.b' => 1, 'a.c' => 'x']);
        $store->put(3, ['a.b' => 2]);

        $this->assertSame(['a' => ['b' => 2, 'c' => 'x']], $store->all(3));

        $store->forget(3, 'a.b');
        $this->assertSame(['a' => ['c' => 'x']], $store->all(3));
        $this->assertSame([], $store->all(4));
    }
}
