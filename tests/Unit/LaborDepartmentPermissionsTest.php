<?php

namespace Tests\Unit;

use App\Models\AffiliationHistory;
use App\Models\User;
use App\Services\SocialInsuranceThresholdNotifier;
use App\Support\DashboardTab;
use App\Support\RegistrySectionByAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 労務部（旧 経理部・総務課メンバーの異動先）が、経理部・総務課と同じ権限を持つことを確認する。
 */
class LaborDepartmentPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function userIn(string $department, ?string $section, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);

        AffiliationHistory::create([
            'user_id' => $user->id,
            'start_date' => '2025-04-01',
            'enrollment_status' => AffiliationHistory::STATUS_ENROLLED,
            'location' => '大阪',
            'department' => $department,
            'section' => $section,
        ]);

        return $user->fresh();
    }

    /**
     * 引数なしの is〜 / can〜 権限判定をすべて比較する（取りこぼし防止）。
     */
    /**
     * 2人の引数なし is〜 / can〜 権限判定がすべて一致することを確認し、比較したメソッド名を返す。
     *
     * @return list<string>
     */
    private function assertSamePermissions(User $expected, User $actual, string $label): array
    {
        $compared = [];
        foreach ((new \ReflectionClass(User::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic()
                || $method->getNumberOfRequiredParameters() > 0
                || $method->getDeclaringClass()->getName() !== User::class
                || ! preg_match('/^(is|can)[A-Z]/', $method->getName())
                || (string) $method->getReturnType() !== 'bool') {
                continue;
            }

            $name = $method->getName();
            $this->assertSame($expected->{$name}(), $actual->{$name}(), "{$name}() differs: {$label}");
            $compared[] = $name;
        }

        return $compared;
    }

    public function test_labor_department_has_exactly_the_same_permissions_as_accounting_general_affairs(): void
    {
        $generalAffairs = $this->userIn('経理部', '総務課', 'ga_member@careearth.info');
        $labor = $this->userIn('労務部', null, 'labor_member@careearth.info');

        $compared = $this->assertSamePermissions($generalAffairs, $labor, '経理部・総務課 vs 労務部');

        // 主要な権限が比較対象に含まれていること
        foreach (['isGeneralAffairs', 'isAccountingDepartment', 'canEditCurrentAffiliationOrg', 'canViewMonthlyAffiliationSnapshots', 'canAccessFinanceHrAdmin'] as $expected) {
            $this->assertContains($expected, $compared);
        }

        $this->assertTrue($labor->isGeneralAffairs());
        $this->assertTrue($labor->isAccountingDepartment());
    }

    public function test_general_affairs_department_has_exactly_the_same_permissions_as_administrative_affairs_section(): void
    {
        $administrativeAffairs = $this->userIn('管理本部', '庶務課', 'admin_affairs@careearth.info');
        $generalAffairsDept = $this->userIn('総務部', null, 'soumu_member@careearth.info');

        $this->assertSamePermissions($administrativeAffairs, $generalAffairsDept, '管理本部・庶務課 vs 総務部');

        $this->assertTrue($generalAffairsDept->canManageDashboardContents());
        $this->assertTrue($generalAffairsDept->canManageEmployeeRegistry());
        $this->assertTrue($generalAffairsDept->canEditEmployeeIdentity());

        foreach (DashboardTab::all() as $tab) {
            $this->assertSame(
                DashboardTab::canViewTab($administrativeAffairs, $tab['key']),
                DashboardTab::canViewTab($generalAffairsDept, $tab['key']),
                "tab {$tab['key']} differs",
            );
        }
    }

    public function test_general_affairs_department_does_not_get_labor_department_permissions(): void
    {
        $generalAffairsDept = $this->userIn('総務部', null, 'soumu_member@careearth.info');

        $this->assertFalse($generalAffairsDept->isGeneralAffairs());
        $this->assertFalse($generalAffairsDept->isAccountingDepartment());
    }

    public function test_labor_department_can_manage_other_employees_affiliations(): void
    {
        $labor = $this->userIn('労務部', null, 'labor_member@careearth.info');
        $other = $this->userIn('営業部', '営業1課', 'sales_member@careearth.info');

        $this->assertTrue($labor->canManageAffiliation($other));
    }

    public function test_labor_department_sees_same_dashboard_tabs(): void
    {
        $generalAffairs = $this->userIn('経理部', '総務課', 'ga_member@careearth.info');
        $labor = $this->userIn('労務部', null, 'labor_member@careearth.info');

        foreach (DashboardTab::all() as $tab) {
            $this->assertSame(
                DashboardTab::canViewTab($generalAffairs, $tab['key']),
                DashboardTab::canViewTab($labor, $tab['key']),
                "tab {$tab['key']} differs",
            );
            $this->assertSame(
                $generalAffairs->canViewDepartmentPortal($tab['key']),
                $labor->canViewDepartmentPortal($tab['key']),
                "portal {$tab['key']} differs",
            );
        }
    }

    public function test_labor_department_receives_social_insurance_notifications(): void
    {
        $this->userIn('労務部', null, 'labor_member@careearth.info');
        $this->userIn('経理部', '総務課', 'ga_member@careearth.info');
        $this->userIn('営業部', '営業1課', 'sales_member@careearth.info');

        $method = new ReflectionMethod(SocialInsuranceThresholdNotifier::class, 'recipientEmails');
        $method->setAccessible(true);
        $recipients = $method->invoke(app(SocialInsuranceThresholdNotifier::class));

        $this->assertContains('labor_member@careearth.info', $recipients);
        $this->assertContains('ga_member@careearth.info', $recipients);
        $this->assertNotContains('sales_member@careearth.info', $recipients);
    }

    public function test_past_labor_affiliation_does_not_grant_permissions(): void
    {
        $user = User::factory()->create();

        AffiliationHistory::create([
            'user_id' => $user->id,
            'start_date' => '2024-01-01',
            'end_date' => '2025-03-31',
            'enrollment_status' => AffiliationHistory::STATUS_MOVED,
            'department' => '労務部',
        ]);
        AffiliationHistory::create([
            'user_id' => $user->id,
            'start_date' => '2025-04-01',
            'enrollment_status' => AffiliationHistory::STATUS_ENROLLED,
            'department' => '営業部',
            'section' => '営業1課',
        ]);

        $this->assertFalse($user->fresh()->isGeneralAffairs());
        $this->assertFalse($user->fresh()->isAccountingDepartment());
    }

    public function test_accounting_department_offers_only_accounting_section_but_keeps_existing_general_affairs(): void
    {
        $this->assertSame(['経理課'], RegistrySectionByAssignment::forSelect('経理部', '大阪'));
        $this->assertSame(['経理課', '総務課'], RegistrySectionByAssignment::forSelect('経理部', '大阪', '総務課'));
    }
}
