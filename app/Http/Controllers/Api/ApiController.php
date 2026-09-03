<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AppError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

abstract class ApiController extends Controller
{
    /**
     * Validate request body against $rules. On failure throws 422 with the
     * exact envelope the Node backend produced:
     *   { success: false, message: 'اطلاعات ارسالی نامعتبر است.', errors: [{field, message}] }
     *
     * @return array validated data
     */
    protected function body(array $rules, ?Request $request = null): array
    {
        $request ??= request();
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            $errors = collect($validator->errors()->messages())
                ->map(fn ($messages, $field) => ['field' => $field, 'message' => $messages[0]])
                ->values()
                ->all();
            throw new AppError('اطلاعات ارسالی نامعتبر است.', 422, $errors);
        }

        return $validator->validated();
    }

    /**
     * Convert camelCase validation keys (firstName, classId, ...) to the
     * snake_case column names the schema uses. Single-word keys are untouched.
     */
    protected function snake(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $out[\Illuminate\Support\Str::snake($k)] = $v;
        }

        return $out;
    }

    /**
     * Validate query parameters — mirrors validateQuery() in the Node backend
     * ('پارامترهای جست‌وجو نامعتبر است.').
     *
     * @return array validated query data
     */
    protected function query(array $rules, ?Request $request = null): array
    {
        $request ??= request();
        $validator = Validator::make($request->query(), $rules);
        if ($validator->fails()) {
            $errors = collect($validator->errors()->messages())
                ->map(fn ($messages, $field) => ['field' => $field, 'message' => $messages[0]])
                ->values()
                ->all();
            throw new AppError('پارامترهای جست‌وجو نامعتبر است.', 422, $errors);
        }

        return $validator->validated();
    }
}
