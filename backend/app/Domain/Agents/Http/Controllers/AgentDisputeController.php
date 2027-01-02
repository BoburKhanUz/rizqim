<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Enums\AgentDisputeKind;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Pay\AgentDisputes;
use App\Domain\Agents\Pay\AgentPayPeriod;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Xato haqida yozish". The answers are read with the pay (AgentShapes::PAY, `disputes`). */
#[Group('RIZQIM agent')]
class AgentDisputeController extends AgentController
{
    /**
     * Say that the pay is wrong
     *
     * `uuid` is made on the phone: sent again, it is answered the same. `text` is needed for `other`. Stops no payment.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . AgentShapes::DISPUTE . '}')]
    #[ApiDocResponse(404, 'not_found: a place they never held', type: AgentShapes::ERROR)]
    #[ApiDocResponse(409, 'dispute_open: the same thing waits for its answer', type: AgentShapes::ERROR)]
    public function store(Request $request, AgentDisputes $disputes): JsonResponse
    {
        $data = $request->validate([
            'uuid' => 'required|uuid',
            'month' => ['required', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/', fn (string $attribute, mixed $month, \Closure $fail) => is_string($month) && $month > substr(AgentPayPeriod::today(), 0, 7) ? $fail('Bu oy hali boshlanmagan.') : null],
            'place_uuid' => 'nullable|uuid',
            'kind' => ['required', Rule::enum(AgentDisputeKind::class)],
            'text' => ['nullable', Rule::requiredIf($request->input('kind') === AgentDisputeKind::OTHER->value), 'string', 'min:3', 'max:500'],
        ], UzValidation::messages(['kind.*' => "Nima noto'g'riligini tanlang.", 'text.required' => "Nima noto'g'riligini yozing."]));

        return $this->success(AgentDisputes::forAgent($disputes->write($this->agent($request), $data)), 'Xabaringiz ofisga yuborildi.', 201);
    }
}
