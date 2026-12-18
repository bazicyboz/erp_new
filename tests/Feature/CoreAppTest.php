<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\NumberSeries;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CoreAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function userWithRole(string $role, array $attrs = []): User
    {
        $user = User::factory()->create($attrs);
        $user->assignRole($role);

        return $user;
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_user_can_sign_in_and_sign_out(): void
    {
        $user = $this->userWithRole('Staff', ['email' => 'lina@example.com']);

        $this->post('/login', ['email' => 'LINA@example.com', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_switched_off_user_cannot_sign_in(): void
    {
        $this->userWithRole('Staff', ['email' => 'off@example.com', 'is_active' => false]);

        $this->post('/login', ['email' => 'off@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_switched_off_user_is_signed_out_on_next_request(): void
    {
        $user = $this->userWithRole('Staff');
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_sign_in_is_rate_limited(): void
    {
        $this->userWithRole('Staff', ['email' => 'x@example.com']);
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => 'x@example.com', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'x@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_every_screen_loads_for_a_director(): void
    {
        $this->actingAs($this->userWithRole('Director'));
        Department::create(['name' => 'Delivery']);

        foreach (['/', '/account', '/admin/users', '/admin/users/create', '/admin/roles', '/admin/company',
            '/admin/departments', '/admin/numbering', '/admin/audit', '/modules/purchases', '/modules/hr'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/roles/'.Role::findByName('Finance')->id.'/edit')->assertOk();
        $this->get('/modules/sales')->assertRedirect(route('sales.overview'));
        $this->get('/modules/nope')->assertNotFound();
    }

    public function test_staff_cannot_reach_admin_screens(): void
    {
        $this->actingAs($this->userWithRole('Staff'));

        $this->get('/')->assertOk()->assertDontSee('Audit log');
        foreach (['/admin/users', '/admin/roles', '/admin/company', '/admin/audit'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_hr_can_add_a_user_with_a_role(): void
    {
        $this->actingAs($this->userWithRole('HR'));

        $this->post('/admin/users', [
            'name' => 'New Person', 'email' => 'New@Example.com', 'roles' => ['Staff'], 'is_active' => '1',
        ])->assertRedirect('/admin/users')->assertSessionHas('status');

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('Staff'));
        $this->assertTrue(AuditLog::where('auditable_type', 'User')->where('auditable_id', $user->id)->where('event', 'created')->exists());
    }

    public function test_the_last_director_cannot_be_removed(): void
    {
        $director = $this->userWithRole('Director');
        $this->actingAs($director);

        $this->put("/admin/users/{$director->id}", [
            'name' => $director->name, 'email' => $director->email, 'roles' => ['Staff'], 'is_active' => '1',
        ])->assertSessionHasErrors('roles');
        $this->assertTrue($director->fresh()->hasRole('Director'));
    }

    public function test_you_cannot_switch_off_your_own_account(): void
    {
        $hr = $this->userWithRole('HR');
        $this->actingAs($hr);

        $this->put("/admin/users/{$hr->id}", [
            'name' => $hr->name, 'email' => $hr->email, 'roles' => ['HR'], 'is_active' => '0',
        ])->assertSessionHasErrors('is_active');
        $this->assertTrue($hr->fresh()->is_active);
    }

    public function test_director_role_cannot_be_edited_but_others_can(): void
    {
        $this->actingAs($this->userWithRole('Director'));

        $this->put('/admin/roles/'.Role::findByName('Director')->id, ['permissions' => []])->assertForbidden();

        $sales = Role::findByName('Sales');
        $this->put("/admin/roles/{$sales->id}", ['permissions' => ['invoices.view']])->assertRedirect('/admin/roles');
        $this->assertSame(['invoices.view'], $sales->fresh()->permissions->pluck('name')->all());
        $this->assertTrue(AuditLog::where('event', 'permissions_changed')->exists());
    }

    public function test_company_settings_validate_uae_ids(): void
    {
        $this->actingAs($this->userWithRole('Director'));

        $this->put('/admin/company', [
            'name' => 'Acme', 'trn' => '123', 'mohre_employer_id' => '12', 'wps_bank_routing_code' => 'abc',
            'fiscal_year_start_month' => 1, 'vat_return_period' => 'quarterly',
        ])->assertSessionHasErrors(['trn', 'mohre_employer_id', 'wps_bank_routing_code']);

        $this->put('/admin/company', [
            'name' => 'Acme', 'legal_name' => 'Acme Technology LLC', 'trn' => '100123456700003', 'emirate' => 'Dubai',
            'mohre_employer_id' => '0000001234567', 'wps_bank_routing_code' => '601234567',
            'fiscal_year_start_month' => 1, 'vat_return_period' => 'quarterly', 'vat_registered' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame([], Company::current()->missingSetup());
    }

    public function test_finance_can_view_but_not_change_company_settings(): void
    {
        $this->actingAs($this->userWithRole('Finance'));

        $this->get('/admin/company')->assertOk()->assertDontSee('Save settings');
        $this->put('/admin/company', ['name' => 'X', 'fiscal_year_start_month' => 1, 'vat_return_period' => 'monthly'])->assertForbidden();
    }

    public function test_number_series_counts_up_and_cannot_go_back(): void
    {
        $this->assertSame('INV-'.now()->year.'-00001', NumberSeries::take('sales_invoice'));
        $this->assertSame('INV-'.now()->year.'-00002', NumberSeries::take('sales_invoice'));
        $this->assertSame('EMP-0001', NumberSeries::take('employee'));

        $this->actingAs($this->userWithRole('Director'));
        $series = NumberSeries::where('document_type', 'sales_invoice')->first();
        $this->put('/admin/numbering', ['series' => [$series->id => ['prefix' => 'INV', 'next_number' => 1, 'padding' => 5, 'include_year' => 1]]])
            ->assertSessionHasErrors("series.{$series->id}.next_number");
    }

    public function test_department_with_people_cannot_be_removed(): void
    {
        $this->actingAs($this->userWithRole('HR'));
        $dept = Department::create(['name' => 'Delivery']);
        User::factory()->create(['department_id' => $dept->id]);

        $this->delete("/admin/departments/{$dept->id}")->assertSessionHasErrors('department');
        $this->assertModelExists($dept);
    }

    public function test_passwords_never_reach_the_audit_log(): void
    {
        $user = $this->userWithRole('Staff');
        $user->update(['password' => 'NewSecret123']);

        foreach (AuditLog::all() as $log) {
            $this->assertArrayNotHasKey('password', $log->new_values ?? []);
            $this->assertArrayNotHasKey('password', $log->old_values ?? []);
        }
    }

    public function test_make_admin_command_creates_a_director(): void
    {
        $this->artisan('erp:make-admin', ['email' => 'Boss@Example.com', 'name' => 'Boss'])->assertSuccessful();
        $this->assertTrue(User::where('email', 'boss@example.com')->firstOrFail()->hasRole('Director'));
    }
}
