<?php

namespace App\Http\Requests\BattleReports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** A moderator approves a report, naming the version they read (its `revision`), so text changed since is never approved unread. */
class ApproveBattleReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('moderate', $this->route('report'));
    }

    /** @return array<string, array<int, mixed>|string> */
    public function rules(): array
    {
        return ['revision' => ['required', 'string', 'max:40']];
    }
}
