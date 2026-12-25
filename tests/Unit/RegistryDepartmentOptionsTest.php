<?php

namespace Tests\Unit;

use App\Support\RegistryDepartmentOptions;
use PHPUnit\Framework\TestCase;

class RegistryDepartmentOptionsTest extends TestCase
{
    public function test_options_match_registry_department_list(): void
    {
        $this->assertSame([
            'M&A戦略推進部',
            'M&A推進事業部',
            '美容事業部',
            '不動産事業部',
            '通信事業部',
            '特定技能事業部',
            '人事部',
            '情報システム部',
            '経理部',
            '総務部',
            '労務部',
            '法務部',
            '経営企画室',
            '食品事業部',
            '管理部',
            '営業部',
            'グローバル事業部',
        ], RegistryDepartmentOptions::options());
    }

    public function test_corporate_headquarters_departments_get_display_label_only(): void
    {
        foreach (['人事部', '情報システム部', '経理部', '総務部', '労務部', '法務部'] as $department) {
            $this->assertSame('コーポレート本部 '.$department, RegistryDepartmentOptions::displayLabel($department));
        }

        $this->assertSame('営業部', RegistryDepartmentOptions::displayLabel('営業部'));
        $this->assertSame('管理本部', RegistryDepartmentOptions::displayLabel('管理本部'));
        $this->assertSame(
            ['人事部' => 'コーポレート本部 人事部', '営業部' => '営業部'],
            RegistryDepartmentOptions::withDisplayLabels(['人事部', '営業部']),
        );
    }

    public function test_display_text_adds_corporate_headquarters_prefix_only_to_whole_department_names(): void
    {
        $cases = [
            '人事部' => 'コーポレート本部 人事部',
            '労務部' => 'コーポレート本部 労務部',
            '情報システム部 / 事業IT推進課' => 'コーポレート本部 情報システム部 / 事業IT推進課',
            '人事部,経営企画室' => 'コーポレート本部 人事部,経営企画室',
            "経理部\n営業部" => "コーポレート本部 経理部\n営業部",
            // 既に付いている・別の語の一部・対象外は変更しない
            'コーポレート本部 人事部' => 'コーポレート本部 人事部',
            '大阪人事部' => '大阪人事部',
            '人事部長' => '人事部長',
            '総務経理部' => '総務経理部',
            // 管理部は「派遣事業部 管理部」、課名「労務法務課」は変更しない
            '管理部 / 労務法務課' => '派遣事業部 管理部 / 労務法務課',
            '営業部' => '営業部',
            '—' => '—',
            '' => '',
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, RegistryDepartmentOptions::displayText($input), (string) $input);
        }

        $this->assertSame('', RegistryDepartmentOptions::displayText(null));
    }

    public function test_display_text_shows_staffing_business_prefix_and_keeps_ma_names(): void
    {
        $cases = [
            '管理部' => '派遣事業部 管理部',
            '管理部 / 業務課' => '派遣事業部 管理部 / 業務課',
            // M&A の2部署は別部署としてそのまま表示
            'M&A戦略推進部' => 'M&A戦略推進部',
            'M&A戦略推進部,経営企画室' => 'M&A戦略推進部,経営企画室',
            // 別の部署名・課名の一部、既に付いているものは変更しない
            '大阪管理部' => '大阪管理部',
            '東京管理部' => '東京管理部',
            '管理部業務課' => '管理部業務課',
            '管理部-アルバイト' => '管理部-アルバイト',
            '派遣事業部 管理部' => '派遣事業部 管理部',
            'M&A推進事業部' => 'M&A推進事業部',
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, RegistryDepartmentOptions::displayText($input), $input);
        }

        $this->assertSame('派遣事業部 管理部', RegistryDepartmentOptions::displayLabel('管理部'));
        $this->assertSame('M&A戦略推進部', RegistryDepartmentOptions::displayLabel('M&A戦略推進部'));
        $this->assertSame('M&A推進事業部', RegistryDepartmentOptions::displayLabel('M&A推進事業部'));
        // 保存値（選択肢の値）: 管理部はそのまま、M&A は両方選べる
        $this->assertContains('管理部', RegistryDepartmentOptions::options());
        $this->assertContains('M&A戦略推進部', RegistryDepartmentOptions::options());
        $this->assertContains('M&A推進事業部', RegistryDepartmentOptions::options());
    }

    public function test_management_headquarters_is_not_offered_but_kept_for_existing_affiliations(): void
    {
        $this->assertNotContains('管理本部', RegistryDepartmentOptions::forLocation(null));
        $this->assertContains('管理本部', RegistryDepartmentOptions::forLocation(null, '管理本部'));
    }

    public function test_dashboard_tabs_for_business_departments(): void
    {
        $this->assertSame(['food'], RegistryDepartmentOptions::dashboardTabsFor('食品事業部'));
        $this->assertSame([], RegistryDepartmentOptions::dashboardTabsFor('Food Sales部'));
        $this->assertSame(['specified-skills', 'real-estate'], RegistryDepartmentOptions::dashboardTabsFor('経理部'));
        $this->assertSame(['dispatch'], RegistryDepartmentOptions::dashboardTabsFor('営業部'));
        $this->assertSame(['dispatch'], RegistryDepartmentOptions::dashboardTabsFor('人材派遣事業部'));
    }

    public function test_legacy_department_names_normalize_to_current(): void
    {
        foreach (['人材派遣事業部', '派遣事業部', '大阪営業部', '東京営業部', '名古屋営業部', '福岡営業部'] as $legacy) {
            $this->assertSame(
                '営業部',
                RegistryDepartmentOptions::normalizeDepartment($legacy),
                $legacy,
            );
        }
        $this->assertSame('営業部', RegistryDepartmentOptions::normalizeDepartment('営業部'));
        $this->assertSame(
            'グローバル事業部',
            RegistryDepartmentOptions::normalizeDepartment('GR部（グローバル部）'),
        );
        $this->assertSame(
            ['department' => '営業部', 'section' => null],
            RegistryDepartmentOptions::resolveAffiliation('人材派遣事業部'),
        );
        $this->assertSame(
            '営業部',
            RegistryDepartmentOptions::registryFormDepartment('大阪営業部', null),
        );
        $this->assertContains(
            '営業部',
            RegistryDepartmentOptions::forSelect('東京営業部'),
        );
        $this->assertNotContains(
            '東京営業部',
            RegistryDepartmentOptions::forSelect('東京営業部'),
        );
    }

    public function test_for_select_appends_legacy_department(): void
    {
        $options = RegistryDepartmentOptions::forSelect('食品部');

        $this->assertSame('食品部', $options[array_key_last($options)]);
        $this->assertContains('食品事業部', $options);
        $this->assertNotContains('Food Sales部', $options);
        $this->assertNotContains('SS課_名古屋', $options);
    }

    public function test_location_adds_only_the_matching_branch_department(): void
    {
        $tokyo = RegistryDepartmentOptions::forLocation('東京');
        $fukuoka = RegistryDepartmentOptions::forLocation('福岡');
        $osaka = RegistryDepartmentOptions::forLocation('大阪');

        $this->assertContains('経営企画室', $osaka);
        $this->assertContains('東京支店', $tokyo);
        $this->assertNotContains('福岡支店', $tokyo);
        $this->assertContains('福岡支店', $fukuoka);
        $this->assertNotContains('東京支店', $fukuoka);
        $this->assertNotContains('東京支店', $osaka);
        $this->assertNotContains('福岡支店', $osaka);
        $this->assertNotContains('東京支店', RegistryDepartmentOptions::forLocation('大阪', '東京支店'));
        $this->assertContains('食品部', RegistryDepartmentOptions::forLocation('大阪', '食品部'));
    }

    public function test_administrative_affairs_section_maps_to_management_headquarters(): void
    {
        $this->assertSame(
            ['department' => '管理本部', 'section' => null],
            RegistryDepartmentOptions::resolveAffiliation('情報システム部', '庶務課'),
        );
        $this->assertSame(
            ['department' => '管理本部', 'section' => null],
            RegistryDepartmentOptions::resolveAffiliation('管理本部', '庶務課'),
        );
    }

    public function test_management_headquarters_registry_form_department(): void
    {
        $this->assertSame(
            '管理本部',
            RegistryDepartmentOptions::registryFormDepartment('管理本部', '庶務課'),
        );
    }
}
