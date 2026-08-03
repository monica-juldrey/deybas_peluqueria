<?php

namespace Tests\Feature\Admin;

use App\Models\Additive;
use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\Client;
use App\Models\Discount;
use App\Models\Service;
use App\Models\User;
use App\Services\BillingReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Monthly billing report and its xlsx download.
 *
 * The export assertions open the produced workbook and read its cells rather than
 * settling for a 200 and a content type — a corrupt or empty spreadsheet answers
 * 200 just as happily as a correct one.
 */
class BillingReportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function employee(string $name = 'Ana Gomez'): User
    {
        return User::factory()->create(['role' => 'employee', 'name' => $name]);
    }

    private function billedService(
        User $employee,
        string $date,
        float $finalPrice,
        string $status = Attention::STATUS_CLOSED,
        float $commissionRate = 50
    ): AttentionService {
        $attention = Attention::create([
            'client_id' => Client::create(['name' => 'Cliente', 'document' => 'D'.rand(100000, 999999)])->id,
            'scheduled_date' => $date,
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => $status,
        ]);

        return $attention->services()->create([
            'service_id' => Service::create(['name' => 'Corte', 'base_price' => $finalPrice, 'duration_minutes' => 60, 'is_active' => true])->id,
            'employee_id' => $employee->id,
            'estimated_price' => $finalPrice,
            'final_price' => $finalPrice,
            'duration_minutes' => 60,
            'commission_rate' => $commissionRate,
            'commission_amount' => $finalPrice * ($commissionRate / 100),
        ]);
    }

    /**
     * Reads the export into an array of rows per sheet.
     */
    private function downloadWorkbook(array $query = []): array
    {
        $response = $this->actingAs($this->admin())
            ->get(route('admin.reports.billing.export', $query));

        $response->assertOk();
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $path = tempnam(sys_get_temp_dir(), 'billing').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        $spreadsheet = IOFactory::load($path);

        $sheets = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            // calculateFormulas: true so the TOTAL row resolves to a number.
            // formatData: FALSE on purpose — with formatting on, the currency mask
            // turns 1000 into the string "1,000.00", and casting that to float
            // yields 1.0, quietly passing assertions that should fail.
            $sheets[$sheet->getTitle()] = $sheet->toArray(null, true, false, false);
        }

        $spreadsheet->disconnectWorksheets();
        @unlink($path);

        return $sheets;
    }

    // ------------------------------------------------------------------ the query

    public function test_only_closed_and_paid_attentions_are_reported(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2026-09-05', 100, Attention::STATUS_CLOSED);
        $this->billedService($employee, '2026-09-06', 100, Attention::STATUS_PAID);
        $this->billedService($employee, '2026-09-07', 100, Attention::STATUS_RESERVED);
        $this->billedService($employee, '2026-09-08', 100, Attention::STATUS_IN_PROGRESS);
        $this->billedService($employee, '2026-09-09', 100, Attention::STATUS_CANCELLED);

        $rows = app(BillingReport::class)->rows(2026, 9);

        $this->assertCount(2, $rows);
    }

    public function test_the_report_covers_the_whole_month_and_nothing_else(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2026-09-01', 100);
        $this->billedService($employee, '2026-09-30', 100);
        $this->billedService($employee, '2026-08-31', 100);
        $this->billedService($employee, '2026-10-01', 100);

        $rows = app(BillingReport::class)->rows(2026, 9);

        $this->assertCount(2, $rows);
    }

    public function test_february_in_a_leap_year_includes_the_29th(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2028-02-29', 100);

        $this->assertCount(1, app(BillingReport::class)->rows(2028, 2));
    }

    public function test_the_report_can_be_filtered_by_employee(): void
    {
        $first = $this->employee('Ana');
        $second = $this->employee('Beto');
        $this->billedService($first, '2026-09-05', 100);
        $this->billedService($second, '2026-09-05', 200);

        $rows = app(BillingReport::class)->rows(2026, 9, $second->id);

        $this->assertCount(1, $rows);
        $this->assertSame('Beto', $rows->first()['employee']);
    }

    /**
     * The invoiced figure is the subtotal, the same basis the quincena uses, so a
     * period's report and its settlement reconcile instead of disagreeing.
     */
    public function test_invoiced_uses_the_subtotal_like_payroll_does(): void
    {
        $employee = $this->employee();
        $service = $this->billedService($employee, '2026-09-05', 100);

        $additive = Additive::create(['name' => 'Ampolla', 'default_price' => 30, 'is_active' => true]);
        $discount = Discount::create(['name' => 'Promo', 'type' => 'fixed', 'value' => 10, 'is_active' => true]);
        $service->additives()->create(['additive_id' => $additive->id, 'price' => 30]);
        $service->discounts()->create(['discount_id' => $discount->id, 'amount' => 10]);

        $rows = app(BillingReport::class)->rows(2026, 9);

        // 100 + 30 - 10
        $this->assertSame(120.0, $rows->first()['invoiced']);
        $this->assertSame(100.0, $rows->first()['final_price']);
        $this->assertSame(30.0, $rows->first()['additives']);
        $this->assertSame(10.0, $rows->first()['discounts']);
    }

    public function test_per_employee_sums_are_grouped_correctly(): void
    {
        $first = $this->employee('Ana');
        $second = $this->employee('Beto');

        $this->billedService($first, '2026-09-05', 100);
        $this->billedService($first, '2026-09-06', 300);
        $this->billedService($second, '2026-09-07', 500);

        $report = app(BillingReport::class);
        $summary = $report->summary($report->rows(2026, 9));

        $this->assertSame(900.0, $summary['totals']['invoiced']);
        $this->assertSame(3, $summary['totals']['count']);

        $perEmployee = collect($summary['per_employee']);
        $this->assertSame(400.0, $perEmployee->firstWhere('employee', 'Ana')['invoiced']);
        $this->assertSame(2, $perEmployee->firstWhere('employee', 'Ana')['count']);
        $this->assertSame(500.0, $perEmployee->firstWhere('employee', 'Beto')['invoiced']);
    }

    public function test_the_settled_flag_reflects_the_payroll_stamp(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2026-09-05', 1000);

        $before = app(BillingReport::class)->rows(2026, 9);
        $this->assertFalse($before->first()['settled']);

        $this->actingAs($this->admin())->post(route('admin.payroll.store'), [
            'employee_id' => $employee->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'percentage' => 50,
            'loan_deduction' => 0,
        ])->assertRedirect();

        $after = app(BillingReport::class)->rows(2026, 9);
        $this->assertTrue($after->first()['settled']);
    }

    // ------------------------------------------------------------------ the screen

    public function test_the_report_screen_renders_with_its_summary(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2026-09-05', 400);

        $this->actingAs($this->admin())
            ->get(route('admin.reports.billing', ['year' => 2026, 'month' => 9]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Reports/Billing')
                ->has('rows', 1)
                ->where('summary.totals.invoiced', fn ($value) => (float) $value === 400.0)
                ->where('summary.totals.commission', fn ($value) => (float) $value === 200.0)
            );
    }

    public function test_an_out_of_range_month_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.reports.billing', ['year' => 2026, 'month' => 47]))
            ->assertSessionHasErrors('month');

        $this->actingAs($this->admin())
            ->get(route('admin.reports.billing', ['year' => 2026, 'month' => 0]))
            ->assertSessionHasErrors('month');
    }

    public function test_employees_cannot_reach_the_report_or_the_export(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee)->get(route('admin.reports.billing'))->assertForbidden();
        $this->actingAs($employee)->get(route('admin.reports.billing.export'))->assertForbidden();
    }

    public function test_guests_cannot_download_the_export(): void
    {
        $this->get(route('admin.reports.billing.export'))->assertRedirect(route('login'));
    }

    // ------------------------------------------------------------------ the workbook

    public function test_the_export_is_a_readable_workbook_with_both_sheets(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2026-09-05', 400);

        $sheets = $this->downloadWorkbook(['year' => 2026, 'month' => 9]);

        $this->assertArrayHasKey('Facturación', $sheets);
        $this->assertArrayHasKey('Resumen por empleado', $sheets);
    }

    public function test_the_detail_sheet_carries_the_headers_and_the_row(): void
    {
        $employee = $this->employee('Ana Gomez');
        $this->billedService($employee, '2026-09-05', 400);

        $detail = $this->downloadWorkbook(['year' => 2026, 'month' => 9])['Facturación'];

        $this->assertSame(
            ['Empleado', 'Fecha', 'Cliente', 'Servicio', 'Precio', 'Adicionales', 'Descuentos', 'Facturado', '% Comisión', 'Comisión', 'Liquidado'],
            array_slice($detail[0], 0, 11)
        );

        $this->assertSame('Ana Gomez', $detail[1][0]);
        $this->assertSame('05/09/2026', $detail[1][1]);
        $this->assertSame(400.0, (float) $detail[1][7]);
        $this->assertSame(200.0, (float) $detail[1][9]);
        $this->assertSame('No', $detail[1][10]);
    }

    /**
     * The TOTAL row is a live SUM formula, so it must evaluate to the real total
     * when the workbook is opened — a broken formula would show as an error to
     * whoever receives the file.
     */
    public function test_the_total_row_sums_the_detail(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2026-09-05', 400);
        $this->billedService($employee, '2026-09-06', 600);

        $detail = $this->downloadWorkbook(['year' => 2026, 'month' => 9])['Facturación'];

        // Header + two data rows, so the TOTAL lands on index 3.
        $this->assertSame('TOTAL', $detail[3][0]);
        $this->assertSame(1000.0, (float) $detail[3][7]);
        $this->assertSame(500.0, (float) $detail[3][9]);
    }

    public function test_the_summary_sheet_totals_per_employee(): void
    {
        $first = $this->employee('Ana');
        $second = $this->employee('Beto');
        $this->billedService($first, '2026-09-05', 100);
        $this->billedService($first, '2026-09-06', 300);
        $this->billedService($second, '2026-09-07', 600);

        $summary = $this->downloadWorkbook(['year' => 2026, 'month' => 9])['Resumen por empleado'];

        $this->assertSame(['Empleado', 'Servicios', 'Facturado', 'Comisión'], array_slice($summary[0], 0, 4));

        $this->assertSame('Ana', $summary[1][0]);
        $this->assertSame(2, (int) $summary[1][1]);
        $this->assertSame(400.0, (float) $summary[1][2]);

        $this->assertSame('Beto', $summary[2][0]);
        $this->assertSame(600.0, (float) $summary[2][2]);

        $this->assertSame('TOTAL', $summary[3][0]);
        $this->assertSame(1000.0, (float) $summary[3][2]);
    }

    /**
     * An empty month must still produce a valid file rather than a crash on the
     * SUM range or a zero-byte download.
     */
    public function test_an_empty_month_still_exports_a_valid_workbook(): void
    {
        $sheets = $this->downloadWorkbook(['year' => 2026, 'month' => 9]);

        $detail = $sheets['Facturación'];
        $this->assertSame('TOTAL', $detail[1][0]);
        $this->assertSame(0.0, (float) $detail[1][7]);

        $this->assertSame('TOTAL', $sheets['Resumen por empleado'][1][0]);
    }

    public function test_cancelled_attentions_are_absent_from_the_workbook(): void
    {
        $employee = $this->employee();
        $this->billedService($employee, '2026-09-05', 400);
        $this->billedService($employee, '2026-09-06', 900, Attention::STATUS_CANCELLED);

        $detail = $this->downloadWorkbook(['year' => 2026, 'month' => 9])['Facturación'];

        // Only the 400 row survives, so the TOTAL cannot include the 900.
        $this->assertSame('TOTAL', $detail[2][0]);
        $this->assertSame(400.0, (float) $detail[2][7]);
    }

    public function test_the_filename_carries_the_period_and_employee(): void
    {
        $employee = $this->employee('Ana Gómez');
        $this->billedService($employee, '2026-09-05', 400);

        $this->actingAs($this->admin())
            ->get(route('admin.reports.billing.export', ['year' => 2026, 'month' => 9]))
            ->assertHeader('content-disposition', 'attachment; filename="facturacion_2026-09.xlsx"');

        $this->actingAs($this->admin())
            ->get(route('admin.reports.billing.export', [
                'year' => 2026,
                'month' => 9,
                'employee_id' => $employee->id,
            ]))
            ->assertHeader('content-disposition', 'attachment; filename="facturacion_2026-09_ana-gomez.xlsx"');
    }

    public function test_the_export_honours_the_employee_filter(): void
    {
        $first = $this->employee('Ana');
        $second = $this->employee('Beto');
        $this->billedService($first, '2026-09-05', 100);
        $this->billedService($second, '2026-09-05', 700);

        $detail = $this->downloadWorkbook([
            'year' => 2026,
            'month' => 9,
            'employee_id' => $second->id,
        ])['Facturación'];

        $this->assertSame('Beto', $detail[1][0]);
        $this->assertSame('TOTAL', $detail[2][0]);
        $this->assertSame(700.0, (float) $detail[2][7]);
    }
}
