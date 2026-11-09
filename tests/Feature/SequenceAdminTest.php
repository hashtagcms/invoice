<?php

namespace HashtagCms\Invoice\Tests\Feature;

use Carbon\CarbonImmutable;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Numbering\SequenceAdmin;
use HashtagCms\Invoice\Settings\InvoiceSettings;
use HashtagCms\Invoice\Tests\TestCase;

class SequenceAdminTest extends TestCase
{
    private function admin(): SequenceAdmin
    {
        return $this->app->make(SequenceAdmin::class);
    }

    private function issue(?string $profile = null, string $date = '2026-03-15', int $site = 1): void
    {
        Invoices::make($profile)->siteId($site)->date($date)->addItem(InvoiceItem::make('x')->unitPrice(1))->pdf();
    }

    private function rowFor(array $rows, string $series): array
    {
        foreach ($rows as $row) {
            if ($row['series'] === $series) {
                return $row;
            }
        }
        $this->fail("No row for series {$series}");
    }

    public function test_rows_list_every_profile_series(): void
    {
        $rows = $this->admin()->rows(1);

        $this->assertEqualsCanonicalizing(['INV', 'QTN', 'CN', 'DN', 'SI'], array_column($rows, 'series'));
        $this->assertSame(0, $this->rowFor($rows, 'INV')['current']);
        $this->assertSame('INV-00001', $this->rowFor($rows, 'INV')['next']);
        $this->assertSame('QTN-00001', $this->rowFor($rows, 'QTN')['next']);
    }

    public function test_rows_follow_the_counters(): void
    {
        $this->issue();
        $this->issue();
        $this->issue('quotation');

        $rows = $this->admin()->rows(1);

        $this->assertSame(2, $this->rowFor($rows, 'INV')['current']);
        $this->assertSame('INV-00003', $this->rowFor($rows, 'INV')['next']);
        $this->assertSame(2, $this->rowFor($rows, 'INV')['recorded_max']);
        $this->assertSame(1, $this->rowFor($rows, 'QTN')['current']);
        $this->assertSame([], array_filter($this->admin()->rows(2), fn ($r) => $r['current'] > 0));
    }

    public function test_series_found_only_in_stored_invoices_are_listed(): void
    {
        Invoices::make()->series('LEGACY')->date('2026-03-15')->addItem(InvoiceItem::make('x')->unitPrice(1))->pdf();

        $this->assertContains('LEGACY', array_column($this->admin()->rows(1), 'series'));
    }

    public function test_the_counter_can_be_raised(): void
    {
        $this->issue();

        $this->admin()->setCounter(1, 'INV', 100);

        $this->assertSame('INV-00101', $this->rowFor($this->admin()->rows(1), 'INV')['next']);
        $this->issue();
        $this->assertSame(101, \HashtagCms\Invoice\Models\InvoiceRecord::orderByDesc('id')->first()->sequence);
    }

    public function test_the_counter_cannot_go_below_a_recorded_number(): void
    {
        $this->issue();
        $this->issue();
        $this->issue();

        try {
            $this->admin()->setCounter(1, 'INV', 1);
            $this->fail('Expected a refusal');
        } catch (InvoiceException $e) {
            $this->assertStringContainsString('3', $e->getMessage());
        }

        $this->admin()->setCounter(1, 'INV', 3);   // equal is fine
        $this->assertSame('INV-00004', $this->rowFor($this->admin()->rows(1), 'INV')['next']);
    }

    public function test_a_recorded_number_still_blocks_after_the_invoice_is_deleted(): void
    {
        $this->issue();
        \HashtagCms\Invoice\Models\InvoiceRecord::first()->delete();

        $this->expectException(InvoiceException::class);
        $this->admin()->setCounter(1, 'INV', 0);
    }

    public function test_an_empty_series_can_be_set_to_zero(): void
    {
        $this->admin()->setCounter(1, 'QTN', 0);

        $this->assertSame('QTN-00001', $this->rowFor($this->admin()->rows(1), 'QTN')['next']);
    }

    public function test_unknown_series_and_negative_values_are_rejected(): void
    {
        foreach ([fn () => $this->admin()->setCounter(1, 'NOPE', 5), fn () => $this->admin()->setCounter(1, 'INV', -1)] as $call) {
            try {
                $call();
                $this->fail('Expected an exception');
            } catch (InvoiceException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_yearly_reset_only_blocks_on_the_same_year(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['serial.reset' => 'yearly', 'serial.format' => '{series}{delimiter}{year}{delimiter}{sequence}']);
        $this->issue(null, '2025-12-31');
        $this->issue(null, '2025-12-31');
        $this->issue(null, '2026-01-02');

        $in2026 = CarbonImmutable::parse('2026-06-01');
        $in2025 = CarbonImmutable::parse('2025-06-01');

        $row2026 = $this->rowFor($this->admin()->rows(1, $in2026), 'INV');
        $this->assertSame(1, $row2026['current']);
        $this->assertSame(1, $row2026['recorded_max']);
        $this->assertSame(2, $this->rowFor($this->admin()->rows(1, $in2025), 'INV')['current']);

        $this->admin()->setCounter(1, 'INV', 2, $in2025);    // fine: 2025 already used 2
        $this->assertSame('INV-2025-00003', $this->rowFor($this->admin()->rows(1, $in2025), 'INV')['next']);

        $this->expectException(InvoiceException::class);
        $this->admin()->setCounter(1, 'INV', 0, $in2026);   // 2026 already recorded 1
    }
}
