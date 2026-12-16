<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\User;
use App\Services\NigerianPayroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    public function test_paye_uses_the_2026_bands(): void
    {
        // ₦500,000 a month, ₦300,000 of it basic. Pension 40,000, NHF 7,500 → ₦5,430,000 a year taxable.
        // 800,000 at 0%, 2,200,000 at 15% = 330,000, 2,430,000 at 18% = 437,400 → 767,400 a year.
        $pay = NigerianPayroll::month(300_000, 500_000);
        $this->assertSame(40_000.0, $pay['pension_employee']);
        $this->assertSame(50_000.0, $pay['pension_employer']);
        $this->assertSame(7_500.0, $pay['nhf_deduction']);
        $this->assertSame(63_950.0, $pay['tax_paye']);
        $this->assertSame(388_550.0, $pay['net_salary']);

        // Rent of ₦2,000,000 takes ₦400,000 off the taxable income: 72,000 a year less tax.
        $this->assertSame(57_950.0, NigerianPayroll::month(300_000, 500_000, 2_000_000)['tax_paye']);
        // The relief stops at ₦500,000 however high the rent.
        $this->assertSame(56_450.0, NigerianPayroll::month(300_000, 500_000, 90_000_000)['tax_paye']);
    }

    public function test_low_earners_pay_no_paye(): void
    {
        $this->assertSame(0.0, NigerianPayroll::month(70_000, 70_000)['tax_paye']);
        $this->assertSame(0.0, NigerianPayroll::month(50_000, 72_000)['tax_paye']);
    }

    public function test_the_batch_uses_the_bands_and_the_company_rates(): void
    {
        $company = Company::create(['name' => 'Test Co', 'code' => 'TEST', 'settings' => ['pension_rate_employee' => 10, 'nhf_rate' => 0]]);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'super_admin']);
        Employee::create(['company_id' => $company->id, 'employee_code' => 'EMP-T1', 'first_name' => 'Ada', 'last_name' => 'Obi', 'email' => 'ada@example.test',
            'designation' => 'Clerk', 'joining_date' => '2026-01-01', 'basic_salary' => 200_000]);
        Sanctum::actingAs($user);

        $this->postJson('/api/hrm/payrolls/generate-batch', ['month' => 'December', 'year' => 2026])->assertOk();
        $slip = Payroll::sole();
        // Gross = 200,000 + 25% housing + 12% transport.
        $this->assertEquals(274_000, $slip->gross_salary);
        $this->assertEquals(27_400, $slip->pension_employee);
        $this->assertEquals(0, $slip->nhf_deduction);
        $this->assertEquals(NigerianPayroll::month(200_000, 274_000, 0, $company->settings)['tax_paye'], $slip->tax_paye);
        $this->assertEquals(round($slip->gross_salary - $slip->pension_employee - $slip->tax_paye, 2), $slip->net_salary);
    }
}
