<?php

namespace App\Models;

use App\Services\ScheduledAffiliationChangeApplier;
use App\Support\EmployeeIdRules;
use App\Support\EmploymentStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    private bool $applyingScheduledAffiliationChanges = false;

    private bool $checkedScheduledAffiliationChanges = false;

    public const ROLE_EMPLOYEE = 'employee';

    public const ROLE_HR = 'hr';

    public const ROLE_ADMIN = 'admin';

    /** 人事部とみなす所属「部」のキーワード */
    public const HR_DEPARTMENT_KEYWORD = '人事';

    /**
     * 出勤管理ボタンの対象となる所属「部」のキーワード（部分一致）
     *
     * @var list<string>
     */
    public const ATTENDANCE_DEPARTMENTS = [
        '営業',
        '人材派遣',
        '特定技能',
        '不動産',
        '通信',
    ];

    /** 不動産社内サイトリンクの対象となる所属「部」のキーワード */
    public const REAL_ESTATE_DEPARTMENT_KEYWORD = '不動産';

    /** @var list<string> */
    public const OFFICE_LOCATIONS = [
        '大阪',
        '東京',
        '名古屋',
        '福岡',
        'ベトナム',
    ];

    public const OFFICE_LOCATION_ALL = '全社';

    /**
     * 備品購入の3万円以上承認を支店長のみとする拠点（部長には送らない）
     *
     * @var list<string>
     */
    public const BRANCH_MANAGER_ONLY_OFFICE_LOCATIONS = [
        '福岡',
        '名古屋',
    ];

    /**
     * 備品購入の3万円以上承認を部長→支店長の2段階とする拠点
     *
     * @var list<string>
     */
    public const DUAL_APPROVAL_OFFICE_LOCATIONS = [
        '東京',
    ];

    /** @var list<string> 東京2段階承認の届先（備品の届先） */
    public const DUAL_APPROVAL_TOKYO_DELIVERY_DESTINATIONS = [
        'tokyo_7F',
        'tokyo_9F',
    ];

    /**
     * 東京で2段階承認の対象となる部・課のキーワード（部分一致）
     *
     * @var list<string>
     */
    public const DUAL_APPROVAL_TOKYO_DEPARTMENT_KEYWORDS = [
        '営業部',
        '人材派遣事業部', // 旧称互換
        'SS課',
        '管理部',
        'グローバル事業部',
        'GR部', // 旧称互換
    ];

    /** @var list<string> */
    public const COMPANY_NAMES = [
        'CareEarth',
        'Care EarthVietnam',
        'GROWTEC',
        'MidEarth',
        'Earth Management',
    ];

    /** @var array<string, string> 社員名簿 CSV「所属」コード → {@see self::COMPANY_NAMES} */
    public const AFFILIATION_CODE_TO_COMPANY = [
        'CE' => 'CareEarth',
        'CEVN' => 'Care EarthVietnam',
        'GT' => 'GROWTEC',
        'EM' => 'Earth Management',
        'ME' => 'MidEarth',
    ];

    /** @var list<string> 詳細情報・社員一覧の状況 */
    public const EMPLOYMENT_STATUS_OPTIONS = [
        '在籍',
        '休職',
        '退職',
    ];

    /** @var list<string> 社員一覧の状況タブ */
    public const EMPLOYMENT_STATUS_TAB_OPTIONS = [
        '全体',
        ...self::EMPLOYMENT_STATUS_OPTIONS,
    ];

    /** @var list<string> 社員一覧の雇用形態フィルタ */
    public const EMPLOYMENT_TYPE_OPTIONS = [
        '正社員',
        'アルバイト',
    ];

    /** 備品購入の全権限を持つ所属「部」のキーワード */
    public const GENERAL_AFFAIRS_DEPARTMENT_KEYWORD = '経理部';

    /** 備品購入の全権限を持つ所属「課」のキーワード */
    public const GENERAL_AFFAIRS_SECTION_KEYWORD = '総務課';

    /**
     * 労務部（旧 経理部・総務課のメンバーの異動先）。
     * 経理部・総務課と同じ権限（経理部の権限＋総務課の権限）を持つ。
     */
    public const LABOR_DEPARTMENT_KEYWORD = '労務部';

    /** 備品購入の部長承認対象となる役職キーワード */
    public const DEPARTMENT_MANAGER_POSITION_KEYWORD = '部長';

    /** 備品購入の支店長承認対象となる役職キーワード */
    public const BRANCH_MANAGER_POSITION_KEYWORD = '支店長';

    /** 人事課とみなす所属「課」のキーワード */
    public const HR_SECTION_KEYWORD = '人事課';

    /** Top Page 編集権限の対象となる所属「課」のキーワード */
    public const ADMINISTRATIVE_AFFAIRS_SECTION_KEYWORD = '庶務課';

    /**
     * 総務部（旧 管理本部・庶務課のメンバーの異動先）。
     * 庶務課と同じ権限（Top Page 編集・社員新規登録／社員ID等の編集）を持つ。
     */
    public const GENERAL_AFFAIRS_HQ_DEPARTMENT_KEYWORD = '総務部';

    /** 役員とみなす所属・役職のキーワード（現在有効な所属のみ） */
    public const EXECUTIVE_KEYWORD = '役員';

    /** 情報システム部の申請とみなす所属キーワード */
    public const INFORMATION_SYSTEMS_DEPARTMENT_KEYWORD = '情報システム';

    /** 経営企画室とみなす所属キーワード（部・課） */
    public const CORPORATE_PLANNING_OFFICE_KEYWORD = '経営企画室';

    /**
     * Top Page 全部署の閲覧・編集をメールで許可するアカウント（デフォルト）。
     * DASHBOARD_MANAGER_EMAILS で上書き（カンマ区切り）。
     *
     * @var list<string>
     */
    public const DEFAULT_DASHBOARD_MANAGER_EMAILS = [
        'ginga_fukui@careearth.info',
    ];

    /**
     * 経理・人事問い合わせ（finance-hr）担当者画面をメールで許可するアカウント（デフォルト）。
     * FINANCE_HR_ADMIN_EMAILS で上書き（カンマ区切り）。
     *
     * @var list<string>
     */
    public const DEFAULT_FINANCE_HR_ADMIN_EMAILS = [
        'ginga_fukui@careearth.info',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'must_change_password',
        'employee_id',
        'google_id',
        'last_name',
        'first_name',
        'role',
        'import_locked',
        'google_access_token',
        'google_refresh_token',
        'google_token_expires_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'google_access_token',
        'google_refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'import_locked' => 'boolean',
            'google_token_expires_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'employee_id';
    }

    public function getRouteKey(): mixed
    {
        $employeeId = $this->getAttribute($this->getRouteKeyName());

        if (is_string($employeeId) && $employeeId !== '') {
            return $employeeId;
        }

        return $this->getKey();
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $field ??= $this->getRouteKeyName();

        $user = $this->where($field, $value)->first();

        if ($user !== null) {
            return $user;
        }

        if (ctype_digit((string) $value)) {
            return $this->where($this->getKeyName(), $value)->first();
        }

        return null;
    }

    public function profile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function hrDetail(): HasOne
    {
        return $this->hasOne(EmployeeHrDetail::class);
    }

    public function affiliationHistories(): HasMany
    {
        return $this->hasMany(AffiliationHistory::class)->orderByDesc('start_date');
    }

    public function scheduledAffiliationChanges(): HasMany
    {
        return $this->hasMany(ScheduledAffiliationChange::class)->orderByDesc('effective_date');
    }

    public function pendingScheduledAffiliationChange(): ?ScheduledAffiliationChange
    {
        if ($this->relationLoaded('scheduledAffiliationChanges')) {
            return $this->scheduledAffiliationChanges
                ->first(fn (ScheduledAffiliationChange $change) => $change->isPending());
        }

        return $this->scheduledAffiliationChanges()
            ->pending()
            ->orderBy('effective_date')
            ->first();
    }

    public function equipmentPurchaseApplications(): HasMany
    {
        return $this->hasMany(EquipmentPurchaseApplication::class)->orderByDesc('created_at');
    }

    public function attendanceNotifications(): HasMany
    {
        return $this->hasMany(AttendanceNotification::class)->orderByDesc('created_at');
    }

    public function developmentRequests(): HasMany
    {
        return $this->hasMany(DevelopmentRequest::class)->orderByDesc('created_at');
    }

    public function currentAffiliation(): ?AffiliationHistory
    {
        $this->applyDueScheduledAffiliationChanges();

        if ($this->relationLoaded('affiliationHistories')) {
            $today = now()->toDateString();

            return $this->affiliationHistories
                ->filter(function (AffiliationHistory $history) use ($today): bool {
                    if ($history->enrollment_status !== AffiliationHistory::STATUS_ENROLLED) {
                        return false;
                    }

                    return $history->end_date === null
                        || $history->end_date->toDateString() >= $today;
                })
                ->sortByDesc(fn (AffiliationHistory $history) => sprintf(
                    '%s-%010d',
                    $history->start_date?->toDateString() ?? '',
                    $history->id,
                ))
                ->first();
        }

        return $this->affiliationHistories()
            ->currentlyActive()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * 在籍中の所属一覧（兼任時は複数）。権限判定はこちらをORで見る。
     *
     * @return Collection<int, AffiliationHistory>
     */
    public function activeAffiliations(): Collection
    {
        $this->applyDueScheduledAffiliationChanges();

        if ($this->relationLoaded('affiliationHistories')) {
            $today = now()->toDateString();

            return $this->affiliationHistories
                ->filter(function (AffiliationHistory $history) use ($today): bool {
                    if ($history->enrollment_status !== AffiliationHistory::STATUS_ENROLLED) {
                        return false;
                    }

                    return $history->end_date === null
                        || $history->end_date->toDateString() >= $today;
                })
                ->values();
        }

        return $this->affiliationHistories()->currentlyActive()->get();
    }

    /**
     * 反映日到来済みの事前登録があれば所属へ反映する（当日以降の初回参照で適用）。
     */
    public function applyDueScheduledAffiliationChanges(): void
    {
        if (! $this->exists || $this->applyingScheduledAffiliationChanges || $this->checkedScheduledAffiliationChanges) {
            return;
        }

        $this->checkedScheduledAffiliationChanges = true;
        $this->applyingScheduledAffiliationChanges = true;

        try {
            app(ScheduledAffiliationChangeApplier::class)->applyDueForUser($this);
        } finally {
            $this->applyingScheduledAffiliationChanges = false;
        }
    }

    /**
     * 在籍中の所属が複数ある場合、指定以外を「他へ移動済」にする。
     */
    public function closeOtherEnrolledAffiliations(?AffiliationHistory $except = null, ?string $endDate = null): void
    {
        $query = $this->affiliationHistories()
            ->where('enrollment_status', AffiliationHistory::STATUS_ENROLLED);

        if ($except) {
            $query->whereKeyNot($except->id);
        }

        $query->each(fn (AffiliationHistory $history) => $history->closeAsMoved($endDate));
    }

    /** 姓と名を半角スペースでつないだ表示名（一覧の日本語名向け） */
    public function familyGivenName(): string
    {
        $name = trim(($this->last_name ?? '').' '.($this->first_name ?? ''));

        if ($name !== '' && $this->last_name !== '未設定') {
            return $name;
        }

        $fallback = trim((string) $this->name);

        return $fallback !== '' && $fallback !== '未設定' ? $fallback : '';
    }

    public function displayName(): string
    {
        $familyGiven = $this->familyGivenName();
        if ($familyGiven !== '') {
            return $familyGiven;
        }

        $profile = $this->relationLoaded('profile')
            ? $this->profile
            : $this->profile()->first();

        if ($profile?->name_kana) {
            return $profile->name_kana;
        }

        if ($profile?->english_name) {
            return $profile->english_name;
        }

        return $this->name;
    }

    /**
     * 備品承認画面の「確認者」表示名。
     * 全部署横断アカウントはログイン名を出さず、入力値または既定ラベルを使う。
     */
    public function equipmentApprovalConfirmName(?string $enteredName = null): string
    {
        if ($this->isGlobalEquipmentApprover()) {
            $entered = trim((string) $enteredName);
            if ($entered !== '') {
                return $entered;
            }

            return (string) env(
                'EQUIPMENT_PURCHASE_GLOBAL_MANAGER_APPROVER_DISPLAY_NAME',
                '上長',
            );
        }

        return $this->displayName();
    }

    /** 社員一覧などで表示する状況（在籍 / 休職 / 退職） */
    public function displayEmploymentStatus(): string
    {
        if (! $this->isListedEmployee()) {
            return '—';
        }

        $hrStatus = trim((string) ($this->hrDetail?->employment_status ?? ''));

        if ($hrStatus === '') {
            return '—';
        }

        $normalized = EmploymentStatus::normalize($hrStatus);

        if (in_array($normalized, self::EMPLOYMENT_STATUS_OPTIONS, true)) {
            return $normalized;
        }

        return '—';
    }

    /** 詳細情報の状況が退職・辞退か（備品承認メール等の宛先除外用） */
    public function isResigned(): bool
    {
        $status = EmploymentStatus::normalize(trim((string) ($this->hrDetail?->employment_status ?? '')));

        return in_array($status, ['退職', '辞退'], true);
    }

    public static function canonicalAffiliationCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '') {
            return null;
        }

        // 社員名簿 CSV の旧コード MD は ME に統一
        if ($code === 'MD') {
            return 'ME';
        }

        return $code;
    }

    public static function mapAffiliationCodeToCompany(string $code): ?string
    {
        $code = self::canonicalAffiliationCode($code) ?? '';

        if ($code === '') {
            return null;
        }

        return self::AFFILIATION_CODE_TO_COMPANY[$code] ?? null;
    }

    public static function mapCompanyToAffiliationCode(?string $company): ?string
    {
        $company = trim((string) $company);

        if ($company === '') {
            return null;
        }

        foreach (self::AFFILIATION_CODE_TO_COMPANY as $code => $name) {
            if ($name === $company) {
                return $code;
            }
        }

        return null;
    }

    public static function affiliationDisplayName(?string $codeOrName): ?string
    {
        $value = trim((string) $codeOrName);

        if ($value === '') {
            return null;
        }

        $fromCode = self::mapAffiliationCodeToCompany($value);

        if ($fromCode !== null) {
            return $fromCode;
        }

        if (in_array($value, self::COMPANY_NAMES, true)) {
            return $value;
        }

        return $value;
    }

    public static function resolveAffiliationCodeForStorage(?string $input): ?string
    {
        $input = trim((string) $input);

        if ($input === '') {
            return null;
        }

        $fromCompany = self::mapCompanyToAffiliationCode($input);

        if ($fromCompany !== null) {
            return $fromCompany;
        }

        $canonical = self::canonicalAffiliationCode($input);

        if ($canonical !== null && array_key_exists($canonical, self::AFFILIATION_CODE_TO_COMPANY)) {
            return $canonical;
        }

        return null;
    }

    /**
     * @return array<string, string> 正式会社名 => 正式会社名
     */
    public static function companyAffiliationSelectOptions(?string $currentCodeOrName = null): array
    {
        $options = [];

        foreach (self::AFFILIATION_CODE_TO_COMPANY as $companyName) {
            $options[$companyName] = $companyName;
        }

        $displayName = self::affiliationDisplayName($currentCodeOrName);

        if ($displayName !== null && $displayName !== '' && ! array_key_exists($displayName, $options)) {
            $options[$displayName] = $displayName;
        }

        return $options;
    }

    /** 社員一覧などで表示する所属会社 */
    public function displayCompany(): string
    {
        $current = $this->currentAffiliation();
        if ($current?->company) {
            return $current->company;
        }

        return $this->latestAffiliation()?->company ?? '—';
    }

    public function latestAffiliation(): ?AffiliationHistory
    {
        if ($this->relationLoaded('affiliationHistories') && $this->affiliationHistories->isNotEmpty()) {
            return $this->affiliationHistories
                ->sortByDesc(fn (AffiliationHistory $history) => sprintf(
                    '%s-%010d',
                    $history->start_date?->toDateString() ?? '',
                    $history->id,
                ))
                ->first();
        }

        return $this->affiliationHistories()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();
    }

    /** 一覧表示などで事前登録の都度チェックを省略する */
    public function skipScheduledAffiliationApply(): void
    {
        $this->checkedScheduledAffiliationChanges = true;
    }

    /**
     * {@see displayCompany()} と同じ基準で所属会社を絞り込む。
     *
     * @param  Builder<User>  $query
     */
    public function scopeWhereDisplayCompany(Builder $query, string $company): void
    {
        $query->where(function (Builder $outer) use ($company) {
            $outer->whereHas('affiliationHistories', function (Builder $affiliationQuery) use ($company) {
                $affiliationQuery
                    ->currentlyActive()
                    ->where('company', $company);
            })->orWhere(function (Builder $fallback) use ($company) {
                $fallback
                    ->whereDoesntHave('affiliationHistories', function (Builder $affiliationQuery) {
                        $affiliationQuery
                            ->currentlyActive()
                            ->whereNotNull('company')
                            ->where('company', '!=', '');
                    })
                    ->whereHas('affiliationHistories', function (Builder $affiliationQuery) use ($company) {
                        $affiliationQuery
                            ->where('company', $company)
                            ->whereRaw(
                                'affiliation_histories.id = (
                                    SELECT ah.id FROM affiliation_histories ah
                                    WHERE ah.user_id = users.id
                                    ORDER BY ah.start_date DESC, ah.id DESC
                                    LIMIT 1
                                )'
                            );
                    });
            });
        });
    }

    /**
     * 社員一覧の状況タブ（在籍・休職・退職・全体）の対象となる登録済み社員か。
     * 正社員・アルバイトは社員IDがなくても対象。IDの形式が不正なアカウントは対象外。
     */
    public function isListedEmployee(): bool
    {
        if (EmployeeIdRules::isValid($this->employee_id)) {
            return true;
        }

        if ($this->employee_id !== null && $this->employee_id !== '') {
            return false;
        }

        if ($this->hasRegistryEmploymentType()) {
            return true;
        }

        // 社員IDなしの退職者も退職一覧に載せる
        $status = EmploymentStatus::normalize(trim((string) ($this->hrDetail?->employment_status ?? '')));

        return in_array($status, ['退職', '辞退'], true);
    }

    /**
     * 社員一覧の状況タブ対象となる登録済み社員に絞り込む。
     * 1〜5桁の数字社員ID、または社員IDなしの正社員・アルバイト。
     *
     * @param  Builder<User>  $query
     */
    public function scopeWhereListedEmployee(Builder $query): void
    {
        $min = EmployeeIdRules::MIN_LENGTH;
        $max = EmployeeIdRules::LENGTH;

        $query->where(function (Builder $listed) use ($min, $max): void {
            $listed->where(function (Builder $withId) use ($min, $max): void {
                $withId->whereNotNull('employee_id')
                    ->where('employee_id', '!=', '')
                    ->whereRaw('LENGTH(employee_id) BETWEEN ? AND ?', [$min, $max]);

                if (DB::connection()->getDriverName() === 'sqlite') {
                    $withId->whereRaw(EmployeeIdRules::sqliteDigitGlobSql());
                } else {
                    $withId->whereRaw("employee_id REGEXP '^[0-9]{".$min.','.$max."}$'");
                }
            })->orWhere(function (Builder $withoutId): void {
                $withoutId
                    ->where(function (Builder $emptyId): void {
                        $emptyId->whereNull('employee_id')->orWhere('employee_id', '');
                    })
                    ->whereHas('hrDetail', function (Builder $hrDetail): void {
                        $hrDetail->whereIn('employment_type', self::EMPLOYMENT_TYPE_OPTIONS);
                    });
            });
        });
    }

    private function hasRegistryEmploymentType(): bool
    {
        $type = trim((string) ($this->hrDetail?->employment_type ?? ''));

        return in_array($type, self::EMPLOYMENT_TYPE_OPTIONS, true);
    }

    /** 社員一覧などで表示する雇用形態 */
    public function displayEmploymentType(): string
    {
        $hrType = trim((string) ($this->hrDetail?->employment_type ?? ''));
        if ($hrType !== '') {
            return $hrType;
        }

        $position = trim((string) ($this->currentAffiliation()?->position ?? ''));
        if (in_array($position, self::EMPLOYMENT_TYPE_OPTIONS, true)) {
            return $position;
        }

        $latest = $this->relationLoaded('affiliationHistories')
            ? $this->affiliationHistories->first()
            : $this->affiliationHistories()->orderByDesc('start_date')->first();
        $latestPosition = trim((string) ($latest?->position ?? ''));
        if (in_array($latestPosition, self::EMPLOYMENT_TYPE_OPTIONS, true)) {
            return $latestPosition;
        }

        return '—';
    }

    /** 社員一覧などで表示する管轄 */
    public function displayJurisdiction(): string
    {
        $value = trim((string) ($this->hrDetail?->jurisdiction ?? ''));

        return $value !== '' ? $value : '—';
    }

    /**
     * 在籍中の所属が2件以上あるときの所属（開始日が古い順、同じ部署・課は1件）。
     *
     * @return Collection<int, AffiliationHistory>|null
     */
    public function concurrentAffiliations(): ?Collection
    {
        $rows = [];

        $affiliations = $this->activeAffiliations()->sortBy(
            fn (AffiliationHistory $affiliation): string => sprintf(
                '%s-%010d',
                $affiliation->start_date?->toDateString() ?? '',
                $affiliation->id,
            ),
        );

        foreach ($affiliations as $affiliation) {
            $department = trim((string) ($affiliation->department ?? ''));
            $section = trim((string) ($affiliation->section ?? ''));

            if ($department === '' && $section === '') {
                continue;
            }

            $key = $department."\0".$section;
            if (isset($rows[$key])) {
                continue;
            }

            $rows[$key] = $affiliation;
        }

        if (count($rows) < 2) {
            return null;
        }

        return collect(array_values($rows));
    }

    /**
     * 在籍中の所属が2件以上あるときの部署・課（開始日が古い順）。
     * 1件以下は null。そのときは詳細情報の部署①・課①を表示する。
     *
     * @return list<array{department: string, section: string, location: string}>|null
     */
    public function concurrentOrgRows(): ?array
    {
        $affiliations = $this->concurrentAffiliations();
        if ($affiliations === null) {
            return null;
        }

        return $affiliations->map(fn (AffiliationHistory $affiliation): array => [
            'department' => trim((string) ($affiliation->department ?? '')),
            'section' => trim((string) ($affiliation->section ?? '')),
            'location' => trim((string) ($affiliation->location ?? '')),
        ])->all();
    }

    /** 社員一覧などで表示する部署。兼任時は在籍中の部署を改行で並べる */
    public function displayDepartmentPrimary(): string
    {
        $rows = $this->concurrentOrgRows();
        if ($rows !== null) {
            return implode("\n", array_map(
                fn (array $row): string => $row['department'] !== '' ? $row['department'] : '—',
                $rows,
            ));
        }

        $value = trim((string) ($this->hrDetail?->department_primary ?? ''));

        return $value !== '' ? $value : '—';
    }

    /** 社員一覧などで表示する課。兼任時は在籍中の課を部署と同じ順で改行して並べる */
    public function displaySectionPrimary(): string
    {
        $rows = $this->concurrentOrgRows();
        if ($rows !== null) {
            return implode("\n", array_map(
                fn (array $row): string => $row['section'] !== '' ? $row['section'] : '—',
                $rows,
            ));
        }

        $value = trim((string) ($this->hrDetail?->section_primary ?? ''));

        return $value !== '' ? $value : '—';
    }

    /** 社員一覧などで表示する役職 */
    public function displayPositionPrimary(): string
    {
        $value = \App\Support\AffiliationPositionSync::normalizeStoredPosition($this->hrDetail?->position_primary);

        return $value !== null ? $value : '—';
    }

    /** 人事部かどうか（users.role が admin、または在籍中の所属「部」に人事を含む） */
    public function isHr(): bool
    {
        return $this->isHrDepartment();
    }

    /** 人事部（部単位）かどうか — 在籍中の所属のいずれか */
    public function isHrDepartment(): bool
    {
        if ($this->role === self::ROLE_ADMIN) {
            return true;
        }

        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => is_string($affiliation->department)
                && $affiliation->department !== ''
                && str_contains($affiliation->department, self::HR_DEPARTMENT_KEYWORD)
        );
    }

    /** 人事課（課単位）かどうか — 在籍中の所属のいずれか */
    public function isHrSection(): bool
    {
        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => is_string($affiliation->section)
                && $affiliation->section !== ''
                && str_contains($affiliation->section, self::HR_SECTION_KEYWORD)
        );
    }

    /** 役員かどうか — 在籍中の所属の部・課・役職に「役員」を含む */
    public function isExecutive(): bool
    {
        return $this->activeAffiliations()->contains(function (AffiliationHistory $affiliation): bool {
            foreach (['department', 'section', 'position'] as $attribute) {
                $value = $affiliation->{$attribute};

                if (is_string($value) && $value !== '' && str_contains($value, self::EXECUTIVE_KEYWORD)) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * 所属変更に合わせて users.role を同期する。
     * 人事部以外へ異動した際に role=hr が残り続けないようにする。
     */
    public function syncRoleFromAffiliation(): void
    {
        if ($this->role !== self::ROLE_HR) {
            return;
        }

        if ($this->isHrDepartment()) {
            return;
        }

        $this->forceFill(['role' => self::ROLE_EMPLOYEE])->save();
    }

    /** 現在の所属の部・課/チーム・期間を編集できるか（情報システム部・人事課・総務課） */
    public function canEditCurrentAffiliationOrg(): bool
    {
        return $this->isInformationSystems()
            || $this->isHrSection()
            || $this->isGeneralAffairs();
    }

    /** 情報システム部かどうか — 在籍中の所属のいずれか */
    public function isInformationSystems(): bool
    {
        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => is_string($affiliation->department)
                && $affiliation->department !== ''
                && str_contains($affiliation->department, self::INFORMATION_SYSTEMS_DEPARTMENT_KEYWORD)
        );
    }

    /** 経営企画室かどうか — 在籍中の所属の部・課に「経営企画室」を含む */
    public function isCorporatePlanningOffice(): bool
    {
        return $this->activeAffiliations()->contains(function (AffiliationHistory $affiliation): bool {
            foreach (['department', 'section'] as $attribute) {
                $value = $affiliation->{$attribute};

                if (is_string($value) && $value !== '' && str_contains($value, self::CORPORATE_PLANNING_OFFICE_KEYWORD)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** 庶務課（または同等権限の総務部）かどうか — 在籍中の所属のいずれか */
    public function isAdministrativeAffairsSection(): bool
    {
        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => (is_string($affiliation->section)
                    && $affiliation->section !== ''
                    && str_contains($affiliation->section, self::ADMINISTRATIVE_AFFAIRS_SECTION_KEYWORD))
                || (is_string($affiliation->department)
                    && $affiliation->department !== ''
                    && str_contains($affiliation->department, self::GENERAL_AFFAIRS_HQ_DEPARTMENT_KEYWORD))
        );
    }

    /** 経理部（または同等権限の労務部）かどうか（部単位・在籍中の所属のいずれか） */
    public function isAccountingDepartment(): bool
    {
        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => is_string($affiliation->department)
                && $affiliation->department !== ''
                && (str_contains($affiliation->department, self::GENERAL_AFFAIRS_DEPARTMENT_KEYWORD)
                    || str_contains($affiliation->department, self::LABOR_DEPARTMENT_KEYWORD))
        );
    }

    /** 月次所属記録の閲覧・保存（経理部・情報システム部のみ） */
    public function canViewMonthlyAffiliationSnapshots(): bool
    {
        return $this->isAccountingDepartment() || $this->isInformationSystems();
    }

    /** 不動産社内サイト（Top Page リンク）の表示対象かどうか */
    public function canViewRealEstatePortalLink(): bool
    {
        return \App\Support\DepartmentPortal::canAccess($this, 'real-estate');
    }

    /** 部署タブの社内サイトリンクの表示対象かどうか（社員共通は対象外） */
    public function canViewDepartmentPortal(string $tabKey): bool
    {
        return \App\Support\DepartmentPortal::canAccess($this, $tabKey);
    }

    /**
     * Top Page のお知らせ・リンク編集
     * （役員・情報システム部・庶務課、または指定メール）
     */
    public function canManageDashboardContents(): bool
    {
        return $this->isExecutive()
            || $this->isInformationSystems()
            || $this->isAdministrativeAffairsSection()
            || $this->isDesignatedDashboardManager();
    }

    /**
     * Top Page 全部署の閲覧・編集を許可されたメールか。
     * DASHBOARD_MANAGER_EMAILS で上書き（カンマ区切り）。未設定時は DEFAULT_DASHBOARD_MANAGER_EMAILS。
     */
    public function isDesignatedDashboardManager(): bool
    {
        $email = strtolower(trim((string) $this->email));

        return $email !== ''
            && in_array($email, self::dashboardManagerEmails(), true);
    }

    /**
     * 経理・人事問い合わせ（finance-hr）担当者画面を閲覧・操作できるか。
     * 人事課・経理部・情報システム部・役員、または指定メール（ginga_fukui 含む）。
     */
    public function canAccessFinanceHrAdmin(): bool
    {
        return $this->isHrSection()
            || $this->isAccountingDepartment()
            || $this->isInformationSystems()
            || $this->isExecutive()
            || $this->isDesignatedFinanceHrAdmin();
    }

    /** 開発依頼の詳細を編集できるか（情報システム部など） */
    public function canEditDevelopmentRequest(): bool
    {
        return $this->affiliationMatchesAnyKeyword(
            config('development_requests.editor_department_keywords', ['情報システム']),
        );
    }

    /** 開発依頼の詳細を閲覧できるか（編集者、または役員など） */
    public function canViewDevelopmentRequestDetail(): bool
    {
        if ($this->canEditDevelopmentRequest()) {
            return true;
        }

        return $this->affiliationMatchesAnyKeyword(
            config('development_requests.viewer_department_keywords', ['役員']),
        );
    }

    /**
     * 在籍中の所属の部・課がキーワードのいずれかを含むか。
     *
     * @param  list<string>|mixed  $keywords
     */
    public function affiliationMatchesAnyKeyword(mixed $keywords): bool
    {
        if (! is_array($keywords) || $keywords === []) {
            return false;
        }

        foreach ($this->activeAffiliations() as $affiliation) {
            $haystacks = array_filter([
                $affiliation->department,
                $affiliation->section,
            ], static fn ($value): bool => is_string($value) && $value !== '');

            if ($haystacks === []) {
                continue;
            }

            foreach ($keywords as $keyword) {
                $keyword = trim((string) $keyword);
                if ($keyword === '') {
                    continue;
                }

                foreach ($haystacks as $haystack) {
                    if (str_contains($haystack, $keyword)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * finance-hr 担当者画面をメールで許可されたアカウントか。
     * FINANCE_HR_ADMIN_EMAILS で上書き（カンマ区切り）。未設定時は DEFAULT_FINANCE_HR_ADMIN_EMAILS。
     */
    public function isDesignatedFinanceHrAdmin(): bool
    {
        $email = strtolower(trim((string) $this->email));

        return $email !== ''
            && in_array($email, self::financeHrAdminEmails(), true);
    }

    /**
     * @return list<string>
     */
    public static function dashboardManagerEmails(): array
    {
        $raw = trim((string) env('DASHBOARD_MANAGER_EMAILS', ''));

        if ($raw !== '') {
            $emails = array_values(array_filter(array_map(
                static fn (string $value): string => strtolower(trim($value)),
                explode(',', $raw),
            )));

            if ($emails !== []) {
                return $emails;
            }
        }

        return array_map(
            static fn (string $value): string => strtolower(trim($value)),
            self::DEFAULT_DASHBOARD_MANAGER_EMAILS,
        );
    }

    /**
     * @return list<string>
     */
    public static function financeHrAdminEmails(): array
    {
        $raw = trim((string) env('FINANCE_HR_ADMIN_EMAILS', ''));

        if ($raw !== '') {
            $emails = array_values(array_filter(array_map(
                static fn (string $value): string => strtolower(trim($value)),
                explode(',', $raw),
            )));

            if ($emails !== []) {
                return $emails;
            }
        }

        return array_map(
            static fn (string $value): string => strtolower(trim($value)),
            self::DEFAULT_FINANCE_HR_ADMIN_EMAILS,
        );
    }

    public function canEditDashboardDepartment(string $department): bool
    {
        if (! $this->canManageDashboardContents()) {
            return false;
        }

        return \App\Support\DashboardTab::findByDepartment($department) !== null;
    }

    /** 不動産部かどうか（部単位・在籍中の所属のいずれか） */
    public function isRealEstateDepartment(): bool
    {
        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => is_string($affiliation->department)
                && $affiliation->department !== ''
                && str_contains($affiliation->department, self::REAL_ESTATE_DEPARTMENT_KEYWORD)
        );
    }

    /** @var list<string> 本人が編集できるプロフィール項目（話せる言語・自己紹介・写真はプロフィール非表示のため空） */
    public const SELF_PROFILE_EDITABLE_FIELDS = [];

    /** @var list<string> プロフィール画面に表示する個人項目（写真のみ） */
    public const PERSONAL_PROFILE_FIELDS = [
        'photo',
    ];

    /** @var list<string> 人事課・総務課・情シス等が他社員向けに編集できるプロフィール項目 */
    public const FULL_PROFILE_EDITABLE_FIELDS = [
        'english_name',
        'name_kana',
        'abbreviated_name',
        'joined_at',
        'nationality',
        'photo',
    ];

    /** 他社員のプロフィール・詳細情報をフル編集できるか（人事課・総務課・情シス・人事部・役員） */
    public function canFullyEditProfile(User $target): bool
    {
        if ($this->id === $target->id) {
            return false;
        }

        return $this->isInformationSystems()
            || $this->isHrSection()
            || $this->isGeneralAffairs()
            || $this->isExecutive()
            || $this->isHrDepartment();
    }

    /**
     * @return list<string>
     */
    public function editableProfileFieldNames(User $target): array
    {
        if ($this->canFullyEditProfile($target)) {
            return self::FULL_PROFILE_EDITABLE_FIELDS;
        }

        if ($this->id === $target->id) {
            return self::SELF_PROFILE_EDITABLE_FIELDS;
        }

        return [];
    }

    public function canEditProfileField(User $target, string $field): bool
    {
        return in_array($field, $this->editableProfileFieldNames($target), true);
    }

    /** 写真をプロフィールに表示できるか（人事課・総務課・情シス等が他社員を閲覧するときのみ） */
    public function canViewPersonalProfileSections(User $target): bool
    {
        return $this->canFullyEditProfile($target);
    }

    /** プロフィール編集画面へのアクセス（項目ごとの編集可否は editableProfileFieldNames で判定） */
    public function canEditProfile(User $target): bool
    {
        return $this->editableProfileFieldNames($target) !== [];
    }

    /** 所属部署の登録・編集（情報システム部・人事課・総務課。在籍中の所属がある一般社員本人は不可） */
    public function canManageAffiliation(User $target): bool
    {
        if ($this->canEditCurrentAffiliationOrg()) {
            return true;
        }

        if ($this->id === $target->id) {
            $current = $target->relationLoaded('affiliationHistories')
                ? $target->currentAffiliation()
                : $target->fresh(['affiliationHistories'])?->currentAffiliation();

            return $current === null || ! $current->isEnrolled();
        }

        return false;
    }

    /** 社員ID・社用メール・姓・名の編集: 新規登録と同じ所属（情シス・人事部かつ人事課・役員・庶務課） */
    public function canEditEmployeeIdentity(?User $target = null): bool
    {
        return $this->canManageEmployeeRegistry();
    }

    /** 社員新規登録・編集画面: 情報システム部、人事部・人事課、役員、庶務課 */
    public function canManageEmployeeRegistry(): bool
    {
        return $this->isInformationSystems()
            || ($this->isHrDepartment() && $this->isHrSection())
            || $this->isExecutive()
            || $this->isAdministrativeAffairsSection();
    }

    /** 社会保険人数（所属会社別）画面: 人事課・総務課のみ */
    public function canViewSocialInsuranceStats(): bool
    {
        return $this->isHrSection() || $this->isGeneralAffairs();
    }

    /** 異動・役職の事前登録: 人事部・人事課のみ */
    public function canScheduleAffiliationChange(): bool
    {
        return $this->isHrDepartment() && $this->isHrSection();
    }

    /** 人事部による社員新規登録時に既定パスワードを使う（情シスは画面で入力） */
    public const DEFAULT_REGISTRY_PASSWORD = 'password';

    public function setsDefaultRegistryPasswordOnCreate(): bool
    {
        return $this->canManageEmployeeRegistry() && ! $this->isInformationSystems();
    }

    /**
     * @return list<string>
     */
    public static function registryDepartmentOptions(?string $current = null, ?string $location = null): array
    {
        return \App\Support\RegistryDepartmentOptions::forLocation($location, $current);
    }

    /**
     * @return list<string>
     */
    public static function registrySectionOptions(?string $current = null): array
    {
        return \App\Support\RegistrySectionOptions::forSelect($current);
    }

    /**
     * @return list<string>
     */
    public static function registrySectionOptionsForAssignment(
        ?string $department,
        ?string $location,
        ?string $current = null,
    ): array {
        return \App\Support\RegistrySectionByAssignment::forSelect($department, $location, $current);
    }

    /**
     * @return list<string>
     */
    public static function registryTeamOptionsForAssignment(
        ?string $department,
        ?string $location,
        ?string $section,
        ?string $current = null,
    ): array {
        return \App\Support\RegistryTeamByAssignment::forSelect($department, $location, $section, $current);
    }

    /**
     * @return list<string>
     */
    public static function registryTeamOptions(?string $current = null): array
    {
        return \App\Support\RegistryTeamOptions::forSelect($current);
    }

    /**
     * @return list<string>
     */
    public static function registryPositionOptions(?string $current = null): array
    {
        return \App\Support\RegistryPositionOptions::forSelect($current);
    }

    /**
     * @return list<string>
     */
    public static function employmentTypeOptions(?string $current = null): array
    {
        return self::selectOptionsWithCurrent(self::EMPLOYMENT_TYPE_OPTIONS, $current);
    }

    /**
     * @return list<string>
     */
    public static function employmentStatusOptions(?string $current = null): array
    {
        return self::selectOptionsWithCurrent(self::EMPLOYMENT_STATUS_OPTIONS, $current);
    }

    /**
     * @return list<string>
     */
    public static function companyOptions(?string $current = null): array
    {
        return self::selectOptionsWithCurrent(self::COMPANY_NAMES, $current);
    }

    /**
     * @return array<string, string> 所属コード => 会社名
     */
    public static function affiliationSelectOptions(?string $currentCode = null): array
    {
        $options = self::AFFILIATION_CODE_TO_COMPANY;

        if ($currentCode === null || $currentCode === '') {
            return $options;
        }

        $normalized = User::canonicalAffiliationCode($currentCode) ?? '';

        if ($normalized !== '' && ! array_key_exists($normalized, $options)) {
            $options[$normalized] = self::mapAffiliationCodeToCompany($normalized) ?? $currentCode;
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function affiliationCodeOptions(?string $current = null): array
    {
        return array_keys(self::affiliationSelectOptions($current));
    }

    /**
     * @param  list<string>  $options
     * @return list<string>
     */
    private static function selectOptionsWithCurrent(array $options, ?string $current): array
    {
        if ($current === null || $current === '' || in_array($current, $options, true)) {
            return $options;
        }

        return [...$options, $current];
    }

    /** プロフィール閲覧時に編集画面へ誘導する（情シス・人事部人事課） */
    public function shouldForceProfileEditMode(User $target): bool
    {
        return $this->canEditProfile($target) && $this->canManageEmployeeRegistry();
    }

    public function canViewAttendanceSection(): bool
    {
        return $this->activeAffiliations()->contains(function (AffiliationHistory $affiliation): bool {
            $department = $affiliation->department;

            if (! is_string($department) || $department === '') {
                return false;
            }

            foreach (self::ATTENDANCE_DEPARTMENTS as $keyword) {
                if (str_contains($department, $keyword)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** 備品購入の申請（全社員） */
    public function canAccessEquipmentPurchaseSettlement(): bool
    {
        return true;
    }

    /** 備品購入一覧で自分の申請を閲覧できるか（全社員） */
    public function canViewOwnEquipmentPurchaseList(): bool
    {
        return true;
    }

    /** 備品購入一覧で全申請を閲覧できるか（経理部・総務課のみ） */
    public function seesAllEquipmentPurchaseList(): bool
    {
        return $this->isGeneralAffairs();
    }

    public function canViewEquipmentPurchaseList(): bool
    {
        return $this->seesAllEquipmentPurchaseList() || $this->canViewOwnEquipmentPurchaseList();
    }

    public function canViewEquipmentPurchaseApplication(EquipmentPurchaseApplication $application): bool
    {
        if ($this->seesAllEquipmentPurchaseList()) {
            return true;
        }

        if (! $this->canViewOwnEquipmentPurchaseList()) {
            return false;
        }

        return $application->user_id === $this->id;
    }

    /** 経理部・総務課かどうか（備品購入の全権限）— 在籍中の所属のいずれか */
    public function isGeneralAffairs(): bool
    {
        return $this->activeAffiliations()->contains(function (AffiliationHistory $affiliation): bool {
            $department = $affiliation->department;
            $section = $affiliation->section;

            if (! is_string($department) || $department === '') {
                return false;
            }

            // 労務部は経理部・総務課と同じ権限（課の指定なし）
            if (str_contains($department, self::LABOR_DEPARTMENT_KEYWORD)) {
                return true;
            }

            return str_contains($department, self::GENERAL_AFFAIRS_DEPARTMENT_KEYWORD)
                && is_string($section)
                && $section !== ''
                && str_contains($section, self::GENERAL_AFFAIRS_SECTION_KEYWORD);
        });
    }

    /** 在籍中の役職に部長があるか（本部長・副部長は除く） */
    public function isDepartmentManager(): bool
    {
        return $this->activeAffiliations()->contains(function (AffiliationHistory $affiliation): bool {
            $position = $affiliation->position;

            if (! is_string($position) || $position === '') {
                return false;
            }

            if (str_contains($position, '本部長') || str_contains($position, '副部長')) {
                return false;
            }

            return str_contains($position, self::DEPARTMENT_MANAGER_POSITION_KEYWORD);
        });
    }

    /** 在籍中の役職に支店長があるか */
    public function isBranchManager(): bool
    {
        return $this->activeAffiliations()->contains(function (AffiliationHistory $affiliation): bool {
            $position = $affiliation->position;

            return is_string($position)
                && $position !== ''
                && str_contains($position, self::BRANCH_MANAGER_POSITION_KEYWORD);
        });
    }

    /** 備品購入の上長承認対象となる部長または支店長かどうか */
    public function isDepartmentOrBranchManager(): bool
    {
        return $this->isDepartmentManager() || $this->isBranchManager();
    }

    /** 所属「部」が情報システム部かどうか */
    public function isInformationSystemsDepartment(?string $department): bool
    {
        return $department && str_contains($department, self::INFORMATION_SYSTEMS_DEPARTMENT_KEYWORD);
    }

    /** 情報システム部申請の指定承認者か（メールアドレスで判定） */
    public function isInformationSystemsRepresentative(): bool
    {
        return $this->isDesignatedInformationSystemsApprover();
    }

    public function isDesignatedInformationSystemsApprover(): bool
    {
        $email = strtolower(trim((string) $this->email));

        return $email !== ''
            && in_array($email, EquipmentPurchaseApplication::informationSystemsApproverEmails(), true);
    }

    public function isDesignatedInternalOver30kApprover(): bool
    {
        $email = strtolower(trim((string) $this->email));

        return $email !== ''
            && in_array($email, EquipmentPurchaseApplication::internalOver30kApproverEmails(), true);
    }

    /** 社内3万円以上の指定承認者が、自分の申請に対して承認依頼メールを受け取るか */
    public function receivesOwnInternalOver30kApprovalRequest(EquipmentPurchaseApplication $application): bool
    {
        return $application->user_id === $this->id
            && $application->requiresInternalOver30kApprover()
            && $this->isDesignatedInternalOver30kApprover();
    }

    /** 食品備品の指定承認者か（桃谷店・物流センター・緊急対応のいずれか） */
    public function isDesignatedFoodApprover(): bool
    {
        $email = strtolower(trim((string) $this->email));

        return $email !== ''
            && in_array($email, EquipmentPurchaseApplication::allFoodDesignatedApproverEmails(), true);
    }

    public function isDesignatedFoodApproverFor(EquipmentPurchaseApplication $application): bool
    {
        $email = strtolower(trim((string) $this->email));

        return $email !== ''
            && in_array($email, $application->foodDesignatedApproverEmails(), true);
    }

    /** 上長以上の備品申請を全部署で承認できる指定アカウントか */
    public function isGlobalEquipmentApprover(): bool
    {
        $email = strtolower(trim((string) $this->email));

        return $email !== ''
            && in_array($email, EquipmentPurchaseApplication::globalManagerApproverEmails(), true);
    }

    /** 部長・支店長承認の対象者か（情報システム部のみは指定承認者、他部署兼任の部長・支店長は可） */
    public function canActAsDepartmentApprover(): bool
    {
        if ($this->isGlobalEquipmentApprover() || $this->isDesignatedInformationSystemsApprover()) {
            return true;
        }

        if (! $this->isDepartmentOrBranchManager()) {
            return false;
        }

        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => is_string($affiliation->department)
                && $affiliation->department !== ''
                && ! $this->isInformationSystemsDepartment($affiliation->department)
        );
    }

    private function applicationMatchesAnyActiveDepartment(EquipmentPurchaseApplication $application): bool
    {
        return $this->activeAffiliations()->contains(
            fn (AffiliationHistory $affiliation): bool => $application->belongsToDepartment($affiliation->department)
        );
    }

    private function approvesByDepartmentRule(EquipmentPurchaseApplication $application): bool
    {
        if ($this->isGlobalEquipmentApprover() && $application->requiresSuperiorApproval()) {
            return true;
        }

        // 情報システム部の申請は金額・申請タイプに関わらず指定承認者（中元）
        if ($application->belongsToInformationSystemsDepartment()) {
            return $this->isDesignatedInformationSystemsApprover();
        }

        if ($application->requiresInternalOver30kApprover()) {
            return $this->isDesignatedInternalOver30kApprover();
        }

        if (! $application->requiresManagerApproval()) {
            return false;
        }

        if ($application->requiresDualApproval()) {
            if ($application->isAwaitingSecondApproval()) {
                return $this->isBranchManager()
                    && $application->matchesOfficeLocationKeywords($this->branchOfficeKeywords());
            }

            if ($application->isAwaitingFirstApproval()) {
                return $this->isDepartmentManager()
                    && $this->applicationMatchesAnyActiveDepartment($application);
            }

            return false;
        }

        if ($this->isDepartmentManager()
            && ! $application->requiresBranchManagerOnlyApproval()
            && $this->applicationMatchesAnyActiveDepartment($application)) {
            return true;
        }

        return $this->isBranchManager()
            && $application->matchesOfficeLocationKeywords($this->branchOfficeKeywords());
    }

    /**
     * 支店長の拠点キーワード（例: 福岡支店 → 福岡）
     *
     * @return list<string>
     */
    public function branchOfficeKeywords(): array
    {
        $keywords = [];

        foreach ($this->activeAffiliations() as $affiliation) {
            foreach (self::OFFICE_LOCATIONS as $location) {
                if ($affiliation->location === $location) {
                    $keywords[] = $location;
                    continue;
                }

                if ($affiliation->department && str_contains($affiliation->department, $location)) {
                    $keywords[] = $location;
                }
            }
        }

        return array_values(array_unique($keywords));
    }

    public function currentDepartment(): ?string
    {
        return $this->currentAffiliation()?->department;
    }

    /** 部長承認: 経理部・総務課は3万円未満（情報システム部以外）、情報システム部は金額問わず指定承認者、社内3万円以上（情シス以外）は指定承認者、部長・支店長はその他の3万円以上かつ同部署。全部署横断アカウントは上長以上を全部署で承認可。食品備品は桃谷店・物流センター・緊急対応の指定承認者 */
    public function canApproveEquipmentPurchase(EquipmentPurchaseApplication $application): bool
    {
        if ($this->isResigned()) {
            return false;
        }

        if ($this->isGlobalEquipmentApprover() && $application->requiresSuperiorApproval()) {
            return true;
        }

        if ($application->requiresFoodDesignatedApprover()) {
            return $this->isDesignatedFoodApproverFor($application);
        }

        // 情報システム部の申請は社内3万円以上ルールより優先し、指定承認者（中元）が承認する
        if ($application->belongsToInformationSystemsDepartment()) {
            return $this->isDesignatedInformationSystemsApprover();
        }

        if ($application->requiresInternalOver30kApprover()) {
            return $this->isDesignatedInternalOver30kApprover();
        }

        if (! $this->canManageEquipmentPurchases()) {
            return false;
        }

        if ($this->isGeneralAffairs()) {
            return $application->requiresGeneralAffairsApproval();
        }

        return $this->approvesByDepartmentRule($application);
    }

    /**
     * 備品購入の承認待ち・承認処理へアクセスできるか
     * （経理部・総務課、部長・支店長、社内3万円以上の指定承認者、情報システム部の指定承認者、食品備品の指定承認者、または全部署横断の上長承認者）
     */
    public function canManageEquipmentPurchases(): bool
    {
        return $this->isGeneralAffairs()
            || $this->isDesignatedInternalOver30kApprover()
            || $this->isDesignatedFoodApprover()
            || $this->isGlobalEquipmentApprover()
            || $this->canActAsDepartmentApprover();
    }

    /** 申請詳細の発注情報（注文日・到着日・領収書）を更新できるか（経理部総務課のみ） */
    public function canUpdateEquipmentPurchaseOrder(EquipmentPurchaseApplication $application): bool
    {
        return $this->isGeneralAffairs()
            && $this->canViewEquipmentPurchaseApplication($application);
    }

    /** 備品一覧の消耗品フラグを更新できるか（経理部・総務課のみ） */
    public function canUpdateEquipmentPurchaseConsumable(EquipmentPurchaseApplication $application): bool
    {
        return $this->isGeneralAffairs()
            && $this->canViewEquipmentPurchaseApplication($application);
    }

    /** @deprecated Use isDepartmentManager() */
    public function isManager(): bool
    {
        return $this->isDepartmentManager();
    }
}
