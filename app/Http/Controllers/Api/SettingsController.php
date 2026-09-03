<?php

namespace App\Http\Controllers\Api;

use App\Models\SchoolSettings;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use Illuminate\Http\Request;

class SettingsController extends ApiController
{
    /**
     * Explicit whitelist of every updatable setting — the client can never
     * write arbitrary columns (mass-assignment defense), each value coerced
     * and validated here rather than trusted raw from the request.
     */
    protected function sanitizeSettings(Request $request): array
    {
        $body = $request->all();
        $next = [];

        foreach ([
            'schoolName' => 150, 'schoolCode' => 30, 'contactEmail' => 100,
            'contactPhone' => 30, 'address' => 255, 'logoUrl' => 255,
        ] as $field => $max) {
            if (array_key_exists($field, $body)) {
                $next[$field] = mb_substr((string) $body[$field], 0, $max);
            }
        }

        if (array_key_exists('currentAcademicYear', $body)) {
            $y = (int) $body['currentAcademicYear'];
            if (! is_int($y) || $y < 2000 || $y > 2100) {
                throw new AppError('سال تحصیلی نامعتبر است.', 422);
            }
            $next['currentAcademicYear'] = $y;
        }
        if (array_key_exists('gradingMax', $body)) {
            $m = (float) $body['gradingMax'];
            if (! is_finite($m) || $m < 1 || $m > 1000) {
                throw new AppError('حداکثر نمره باید بین ۱ و ۱۰۰۰ باشد.', 422);
            }
            $next['gradingMax'] = $m;
        }
        if (array_key_exists('passingScore', $body)) {
            $p = (float) $body['passingScore'];
            if (! is_finite($p) || $p < 0 || $p > 100) {
                throw new AppError('نمره قبولی (درصد) باید بین ۰ و ۱۰۰ باشد.', 422);
            }
            $next['passingScore'] = $p;
        }
        if (array_key_exists('currency', $body)) {
            $next['currency'] = mb_substr((string) $body['currency'], 0, 20);
        }
        if (array_key_exists('currencySymbol', $body)) {
            $next['currencySymbol'] = mb_substr((string) $body['currencySymbol'], 0, 20);
        }
        if (array_key_exists('defaultTheme', $body)) {
            if (! in_array($body['defaultTheme'], ['light', 'dark'], true)) {
                throw new AppError('قالب پیش‌فرض نامعتبر است.', 422);
            }
            $next['defaultTheme'] = $body['defaultTheme'];
        }

        return $next;
    }

    protected function settings(): SchoolSettings
    {
        return SchoolSettings::firstOrCreate(['id' => 1]);
    }

    public function get(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->settings()]);
    }

    public function update(Request $request)
    {
        $next = $this->sanitizeSettings($request);

        // The sanitizer works with the API's camelCase field names; the DB
        // columns are snake_case — map before persisting.
        $map = [
            'schoolName' => 'school_name',
            'schoolCode' => 'school_code',
            'contactEmail' => 'contact_email',
            'contactPhone' => 'contact_phone',
            'address' => 'address',
            'logoUrl' => 'logo_url',
            'currentAcademicYear' => 'current_academic_year',
            'gradingMax' => 'grading_max',
            'passingScore' => 'passing_score',
            'currency' => 'currency',
            'currencySymbol' => 'currency_symbol',
            'defaultTheme' => 'default_theme',
        ];
        $db = [];
        foreach ($next as $key => $value) {
            $db[$map[$key] ?? $key] = $value;
        }

        $settings = $this->settings();
        $settings->update($db);
        AuditLogger::log($request, 'settings.update', 'SchoolSettings', 1, array_keys($next));

        return response()->json([
            'success' => true,
            'message' => 'تنظیمات ذخیره شد.',
            'data' => $settings,
        ]);
    }

    /**
     * Public label lookup — one grouped map of every Persian status/type label
     * (assessment, exam, article, student, attendance). Available to all
     * signed-in roles so new pages read labels from here instead of copying
     * the maps; rows already carry their own serialized *Label fields.
     */
    public function labels(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => Constants::labelGroups(),
        ]);
    }

    /**
     * Public branding endpoint — non-sensitive school identity & money
     * formatting every signed-in role needs.
     */
    public function branding(Request $request)
    {
        $settings = $this->settings();

        return response()->json([
            'success' => true,
            'data' => [
                'schoolName' => $settings->school_name,
                'logoUrl' => $settings->logo_url,
                'contactEmail' => $settings->contact_email,
                'contactPhone' => $settings->contact_phone,
                'address' => $settings->address,
                'currentAcademicYear' => $settings->current_academic_year ?: (int) date('Y'),
                'currency' => $settings->currency,
                'currencySymbol' => $settings->currency_symbol,
                'gradingMax' => (float) ($settings->grading_max ?: 20),
                'passingScore' => (float) ($settings->passing_score ?: 50),
                'defaultTheme' => $settings->default_theme,
            ],
        ]);
    }
}
