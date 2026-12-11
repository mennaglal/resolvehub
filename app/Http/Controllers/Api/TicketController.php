<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChangeTicketStatusRequest;
use App\Http\Requests\Api\StoreTicketRequest;
use App\Http\Resources\TicketResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TicketController extends Controller
{
    /** Relations every ticket response needs (translations avoid N+1 on category names). */
    private const RELATIONS = ['customer', 'assignedAgent', 'category.translations'];

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Ticket::class);

        $user = $request->user();

        $query = match (true) {
            $user->isAdmin() => Ticket::query(),
            $user->isSupportAgent() => Ticket::assignedTo($user),
            default => Ticket::ownedBy($user),
        };

        $tickets = $query
            ->with(self::RELATIONS)
            ->latest()
            ->paginate(15);

        return ApiResponse::success(
            data: TicketResource::collection($tickets)->resolve($request),
            message: 'Tickets retrieved successfully.',
            meta: [
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'per_page' => $tickets->perPage(),
                'total' => $tickets->total(),
            ]
        );
    }

    public function store(StoreTicketRequest $request)
    {
        Gate::authorize('create', Ticket::class);

        $validated = $request->validated();

        // Defaults are set explicitly: a freshly created model does not
        // contain DB defaults, so the response would otherwise miss them.
        $ticket = Ticket::create([
            ...$validated,
            'customer_id' => $request->user()->id,
            'status' => TicketStatus::Open,
            'priority' => $validated['priority'] ?? TicketPriority::Medium,
        ]);

        $ticket->load(self::RELATIONS);

        return ApiResponse::success(
            data: (new TicketResource($ticket))->resolve($request),
            message: 'Ticket created successfully.',
            status: 201
        );
    }

    public function updateStatus(ChangeTicketStatusRequest $request, Ticket $ticket)
    {
        // Authorization (changeStatus policy) and transition validation
        // both happen in ChangeTicketStatusRequest.
        $ticket->transitionTo($request->enum('status', TicketStatus::class));

        $ticket->load(self::RELATIONS);

        return ApiResponse::success(
            data: (new TicketResource($ticket))->resolve($request),
            message: 'Ticket status updated successfully.'
        );
    }
}
