<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Pay\AgentPayPage;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Haqim": what an agent earned and was paid. */
#[Group('RIZQIM agent')]
class AgentPayController extends AgentController
{
    public function __construct(private readonly AgentPayPage $page) {}

    /**
     * Haqim: a month of the agent's pay
     *
     * `month` YYYY-MM, this one when it is not sent; `months`: those to choose from. By place, never by order. What the office has not
     * typed yet is said with `set` false, never with a number.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PAY . '}')]
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/']], UzValidation::messages());

        return $this->success($this->page->month($this->agent($request), $data['month'] ?? null));
    }
}
