<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\People\AgentOffice;
use App\Domain\Pos\Booking\UzPhone;
use App\Http\Requests\Admin\AdminRules;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Agentlar → Umumiy: RIZQIM's field agents (docs/AGENTS.md). Reads need admin.agents.view, changes admin.agents.manage and, but for
 * giving an application, a step-up. Phones are masked unless admin.pii.view. Off (AGENTS_ENABLED): 404.
 */
#[Group('Admin')]
class AdminAgentController extends AdminController
{
    private const BY_HAND = "Taklif tayyor, lekin SMS ketmadi. Havolani agentga o'zingiz yuboring.";

    public function __construct(private readonly AgentOffice $office) {}

    /**
     * The agents
     *
     * All of them: those who work first, then the invited, then the blocked. `totals.waiting`: places to be checked; `totals.unassigned`:
     * places not open yet whose agent is blocked. `areas`: the regions and districts an agent may be given.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::AGENTS . '}')]
    public function index(Request $request): JsonResponse
    {
        return $this->success($this->office->all($this->member($request)));
    }

    /**
     * Invite an agent
     *
     * By name, phone and area. The one-time link goes to the phone by SMS and is shown in this answer only. Step-up required.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::INVITED . '}')]
    #[ApiDocResponse(409, 'agent_exists; blocked: an agent who worked with this phone, to be unblocked instead', type: AdminAgentShapes::ERROR)]
    public function store(Request $request): JsonResponse
    {
        // However it is typed; one that is no Uzbek number is as good as none
        $request->merge(['phone' => UzPhone::normalize(is_string($request->input('phone')) ? $request->input('phone') : null)]);
        $data = $request->validate([
            'name' => 'required|string|min:2|max:100',
            'phone' => 'required|string|max:20',
            'region_id' => [...UzValidation::rowId(true), Rule::exists('regions', 'id')],
            // Null: the whole region
            'district_id' => [...UzValidation::rowId(), Rule::exists('districts', 'id')->where('region_id', is_numeric($request->input('region_id')) ? (int) $request->input('region_id') : 0)],
        ], UzValidation::messages(['name.*' => 'Agentning ismini yozing.', 'phone.required' => "Telefon raqami noto'g'ri. Masalan: +998 90 123 45 67.", 'region_id.*' => 'Hududni tanlang.', 'district_id.*' => 'Bu tuman tanlangan hududda topilmadi.']));
        try {
            $invited = $this->office->invite($data['name'], $data['phone'], (int) $data['region_id'], isset($data['district_id']) ? (int) $data['district_id'] : null, $this->member($request));
        } catch (AgentRefusal $refusal) {
            // The sentence of this word is for the agent
            return $refusal->reason === AgentReason::BLOCKED ? $this->refuse("Bu raqam bloklangan agentniki. Yangi taklif yubormang, ro'yxatdan topib, uni blokdan chiqaring.", $refusal->reason->value, 409) : throw $refusal;
        }

        return $this->success($invited, $invited['sms_sent'] ? 'Taklif yuborildi.' : self::BY_HAND, 201);
    }

    /**
     * A new invitation
     *
     * The old link stops working. Step-up required.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::INVITED . '}')]
    #[ApiDocResponse(409, 'already_joined, blocked', type: AdminAgentShapes::ERROR)]
    public function invite(Request $request, string $id): JsonResponse
    {
        try {
            $invited = $this->office->inviteAgain((int) $id, $this->member($request));
        } catch (AgentRefusal $refusal) {
            // The sentence of this word is for the agent
            return $refusal->reason === AgentReason::BLOCKED ? $this->refuse('Bu agent bloklangan. Avval uni blokdan chiqaring.', $refusal->reason->value, 409) : throw $refusal;
        }

        return $this->success($invited, $invited['sms_sent'] ? 'Yangi taklif yuborildi.' : self::BY_HAND);
    }

    /**
     * Block an agent
     *
     * They are signed out everywhere at once; their places stay theirs until moved, their contract ends with this day. Step-up required.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::AGENT . '}')]
    public function block(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->success($this->office->block((int) $id, trim($data['reason']), $this->member($request)), 'Agent bloklandi.');
    }

    /**
     * Let a blocked agent back
     *
     * With a new invitation: their old Telegram account opens nothing until the link is used. Step-up required.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::INVITED . '}')]
    #[ApiDocResponse(409, 'agent_exists: the phone is another agent\'s now', type: AdminAgentShapes::ERROR)]
    public function unblock(Request $request, string $id): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        $invited = $this->office->inviteAgain((int) $id, $this->member($request), unblock: true);

        return $this->success($invited, $invited['sms_sent'] ? 'Agent blokdan chiqarildi, yangi taklif yuborildi.' : 'Agent blokdan chiqarildi. ' . self::BY_HAND);
    }

    /**
     * Move an agent's places to another agent
     *
     * `place_uuids`, or `all`: every place that is not given up. Of an open one the orders from now on are the other agent's. Step-up required; an Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::MOVED . '}')]
    #[ApiDocResponse(409, 'target_not_active; own_place: one of them is the restaurant of the agent who would get it', type: AdminAgentShapes::ERROR)]
    public function movePlaces(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'to_agent_id' => UzValidation::rowId(true),
            'all' => 'nullable|boolean',
            'place_uuids' => 'required_unless:all,true|array|min:1|max:500',
            'place_uuids.*' => 'uuid',
        ], UzValidation::messages(['place_uuids.required_unless' => 'Kamida bitta joy tanlang.']));

        $moved = $this->office->movePlaces((int) $id, (int) $data['to_agent_id'], $request->boolean('all') ? null : array_values($data['place_uuids']), $this->member($request));

        return $this->success(['moved' => $moved], $moved > 0 ? "Joylar boshqa agentga o'tkazildi." : "O'tkaziladigan joy topilmadi.");
    }

    /**
     * Give an application from the site to an agent
     *
     * It appears on the agent's "Bugun" page. The answer is also the key `agent` of the application's card.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::APPLICATION_AGENT . '}')]
    #[ApiDocResponse(409, 'has_agent, application_closed, target_not_active, own_place', type: AdminAgentShapes::ERROR)]
    public function giveApplication(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['agent_id' => UzValidation::rowId(true)], UzValidation::messages());

        return $this->success($this->office->giveApplication($uuid, (int) $data['agent_id'], $this->member($request)), 'Ariza agentga berildi.');
    }
}
