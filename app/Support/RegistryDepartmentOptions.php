<?php

namespace App\Support;

class RegistryDepartmentOptions
{
    public const FOOD_DEPARTMENT = '食品事業部';

    public const MANAGEMENT_HEADQUARTERS = '管理本部';

    public const STAFFING_DEPARTMENT = '営業部';

    /** @var array<string, string> 旧部署名 → 現行名 */
    public const LEGACY_DEPARTMENT_ALIASES = [
        '人材派遣事業部' => self::STAFFING_DEPARTMENT,
        '派遣事業部' => self::STAFFING_DEPARTMENT,
        '大阪営業部' => self::STAFFING_DEPARTMENT,
        '東京営業部' => self::STAFFING_DEPARTMENT,
        '名古屋営業部' => self::STAFFING_DEPARTMENT,
        '福岡営業部' => self::STAFFING_DEPARTMENT,
        'GR部（グローバル部）' => RegistryGrAssignment::DEPARTMENT,
        'GR部(グローバル部)' => RegistryGrAssignment::DEPARTMENT,
    ];

    /**
     * 社員登録フォームの所属部署（DB に保存される値）。
     *
     * 管理本部は新規選択肢から外したが、既に管理本部の所属は編集画面で現在値として表示・保存できる。
     *
     * @var list<string>
     */
    public const OPTIONS = [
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
        self::FOOD_DEPARTMENT,
        '管理部',
        self::STAFFING_DEPARTMENT,
        RegistryGrAssignment::DEPARTMENT,
    ];

    /** プルダウン表示用の本部名（保存値には含めない） */
    public const CORPORATE_HEADQUARTERS_LABEL = 'コーポレート本部';

    /** @var list<string> プルダウンで「コーポレート本部 ○○部」と表示する部署 */
    public const CORPORATE_HEADQUARTERS_DEPARTMENTS = [
        '人事部',
        '情報システム部',
        '経理部',
        '総務部',
        '労務部',
        '法務部',
    ];

    /** 画面表示用の事業部名（保存値には含めない） */
    public const STAFFING_BUSINESS_LABEL = '派遣事業部';

    /** @var list<string> 画面で「派遣事業部 ○○部」と表示する部署 */
    public const STAFFING_BUSINESS_DEPARTMENTS = [
        '管理部',
    ];

    /**
     * 社員登録の所属部署ごとに付与する Top Page タブ（社員共通・社用車を除く）。
     *
     * @var array<string, list<string>>
     */
    public const DASHBOARD_TABS = [
        '美容事業部' => ['beauty'],
        '不動産事業部' => ['real-estate'],
        '通信事業部' => ['telecom'],
        '特定技能事業部' => ['specified-skills'],
        '経理部' => ['specified-skills', 'real-estate'],
        '労務部' => ['specified-skills', 'real-estate'],
        self::FOOD_DEPARTMENT => ['food'],
        'Food Sales部' => ['food'],
        'Food Retail部' => ['food'],
        'Food Logistic部' => ['food'],
        'Food GA部' => ['food'],
        self::STAFFING_DEPARTMENT => ['dispatch'],
    ];

    /** @var array<string, string> 管轄 → その管轄のときだけ部署に出す支店 */
    public const LOCATION_BRANCH_DEPARTMENTS = [
        '東京' => '東京支店',
        '福岡' => '福岡支店',
    ];

    /**
     * @var array<string, array{department: string, section: ?string}>
     */
    private const AFFILIATION_MAP = [
        'M&A戦略推進部' => ['department' => 'M&A戦略推進部', 'section' => null],
        'M&A推進事業部' => ['department' => 'M&A推進事業部', 'section' => null],
        '美容事業部' => ['department' => '美容事業部', 'section' => null],
        '不動産事業部' => ['department' => '不動産事業部', 'section' => null],
        '通信事業部' => ['department' => '通信事業部', 'section' => null],
        '特定技能事業部' => ['department' => '特定技能事業部', 'section' => null],
        '経理部' => ['department' => '経理部', 'section' => null],
        '情報システム部' => ['department' => '情報システム部', 'section' => null],
        '人事部' => ['department' => '人事部', 'section' => null],
        '総務部' => ['department' => '総務部', 'section' => null],
        '労務部' => ['department' => '労務部', 'section' => null],
        '法務部' => ['department' => '法務部', 'section' => null],
        '経営企画室' => ['department' => '経営企画室', 'section' => null],
        '東京支店' => ['department' => '東京支店', 'section' => null],
        '福岡支店' => ['department' => '福岡支店', 'section' => null],
        self::FOOD_DEPARTMENT => ['department' => self::FOOD_DEPARTMENT, 'section' => null],
        'Food Sales部' => ['department' => 'Food Sales部', 'section' => null],
        'Food Retail部' => ['department' => 'Food Retail部', 'section' => null],
        'Food Logistic部' => ['department' => 'Food Logistic部', 'section' => null],
        'Food GA部' => ['department' => 'Food GA部', 'section' => null],
        '管理部' => ['department' => '管理部', 'section' => null],
        self::MANAGEMENT_HEADQUARTERS => ['department' => self::MANAGEMENT_HEADQUARTERS, 'section' => null],
        self::STAFFING_DEPARTMENT => ['department' => self::STAFFING_DEPARTMENT, 'section' => null],
        RegistryGrAssignment::DEPARTMENT => ['department' => RegistryGrAssignment::DEPARTMENT, 'section' => null],
    ];

    /**
     * @return list<string>
     */
    public static function options(): array
    {
        return self::OPTIONS;
    }

    /** プルダウン・画面に表示するラベル（保存値はそのまま） */
    public static function displayLabel(string $department): string
    {
        return self::displayLabels()[$department] ?? $department;
    }

    /**
     * 画面表示用: 文字列中の対象部署名を表示ラベルに置き換える（保存値・CSV には使わない）。
     *
     * 「人事部」「人事部,経営企画室」「情報システム部 / 事業IT推進課」、改行区切りなどに対応。
     * 「大阪人事部」「管理部業務課」のように別の語の一部になっている場合や、既に付いている場合は変更しない。
     */
    public static function displayText(?string $text): string
    {
        $text = (string) $text;
        if ($text === '') {
            return $text;
        }

        $labels = self::displayLabels();
        $names = implode('|', array_map(
            fn (string $name): string => preg_quote($name, '/'),
            array_keys($labels),
        ));
        $boundary = '\s,、\/／・（）()';
        $alreadyPrefixed = implode('|', array_map(
            fn (string $prefix): string => preg_quote($prefix.' ', '/'),
            [self::CORPORATE_HEADQUARTERS_LABEL, self::STAFFING_BUSINESS_LABEL],
        ));

        return (string) preg_replace_callback(
            '/(?<![^'.$boundary.'])(?<!'.$alreadyPrefixed.')('.$names.')(?![^'.$boundary.'])/u',
            fn (array $match): string => $labels[$match[1]] ?? $match[1],
            $text,
        );
    }

    /**
     * 保存値 → 表示ラベルの対応（JS のプルダウン再構築用）。
     *
     * @return array<string, string>
     */
    public static function displayLabels(): array
    {
        $labels = [];
        foreach (self::CORPORATE_HEADQUARTERS_DEPARTMENTS as $department) {
            $labels[$department] = self::CORPORATE_HEADQUARTERS_LABEL.' '.$department;
        }
        foreach (self::STAFFING_BUSINESS_DEPARTMENTS as $department) {
            $labels[$department] = self::STAFFING_BUSINESS_LABEL.' '.$department;
        }

        return $labels;
    }

    /**
     * @param  list<string>  $departments
     * @return array<string, string> 保存値 → 表示ラベル
     */
    public static function withDisplayLabels(array $departments): array
    {
        $labeled = [];
        foreach ($departments as $department) {
            $labeled[$department] = self::displayLabel($department);
        }

        return $labeled;
    }

    public static function normalizeDepartment(?string $department): string
    {
        $department = trim((string) $department);

        return self::LEGACY_DEPARTMENT_ALIASES[$department] ?? $department;
    }

    public static function isRegistryDepartment(?string $department): bool
    {
        $department = self::normalizeDepartment($department);

        return $department !== ''
            && in_array($department, self::OPTIONS, true);
    }

    /**
     * @return list<string>
     */
    public static function dashboardTabsFor(?string $registryDepartment): array
    {
        $registryDepartment = self::normalizeDepartment($registryDepartment);

        if (! self::isRegistryDepartment($registryDepartment)) {
            return [];
        }

        return self::DASHBOARD_TABS[$registryDepartment] ?? [];
    }

    /**
     * @return array{department: string, section: ?string}
     */
    public static function resolveAffiliation(string $registryDepartment, ?string $section = null): array
    {
        if (trim((string) $section) === '庶務課') {
            return ['department' => self::MANAGEMENT_HEADQUARTERS, 'section' => null];
        }

        $registryDepartment = self::normalizeDepartment($registryDepartment);

        return self::AFFILIATION_MAP[$registryDepartment]
            ?? ['department' => $registryDepartment, 'section' => null];
    }

    public static function registryFormDepartment(?string $storedDepartment, ?string $storedSection): string
    {
        $storedDepartment = self::normalizeDepartment($storedDepartment);

        if ($storedDepartment === self::MANAGEMENT_HEADQUARTERS) {
            return self::MANAGEMENT_HEADQUARTERS;
        }

        if (RegistrySectionByAssignment::isStandaloneSection($storedSection)) {
            return '';
        }

        return $storedDepartment;
    }

    public static function hrDetailDepartment(?string $registryDepartment, ?string $section): ?string
    {
        if (RegistrySectionByAssignment::isStandaloneSection($section)) {
            return self::MANAGEMENT_HEADQUARTERS;
        }

        $registryDepartment = self::normalizeDepartment($registryDepartment);

        return $registryDepartment !== '' ? $registryDepartment : null;
    }

    /**
     * @return list<string>
     */
    public static function forSelect(?string $current = null): array
    {
        return self::forLocation(null, $current);
    }

    public static function branchDepartmentForLocation(?string $location): ?string
    {
        $location = trim((string) $location);

        return self::LOCATION_BRANCH_DEPARTMENTS[$location] ?? null;
    }

    /**
     * 管轄が東京・福岡のときだけ、対応する支店を部署の選択肢に含める。
     *
     * @return list<string>
     */
    public static function forLocation(?string $location, ?string $current = null): array
    {
        $options = self::options();
        $branch = self::branchDepartmentForLocation($location);

        if ($branch !== null && ! in_array($branch, $options, true)) {
            $options[] = $branch;
        }

        $current = self::normalizeDepartment($current);

        if ($current === '' || in_array($current, $options, true)) {
            return $options;
        }

        if (in_array($current, self::LOCATION_BRANCH_DEPARTMENTS, true)) {
            return $options;
        }

        return [...$options, $current];
    }
}
