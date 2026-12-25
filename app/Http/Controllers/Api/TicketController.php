<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\TicketCreated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AssignTicketRequest;
use App\Http\Requests\Api\ChangeTicketStatusRequest;
use App\Http\Requests\Api\StoreTicketRequest;
use App\Http\Requests\Api\UpdateTicketRequest;
use App\Http\Resources\TicketResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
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

        return $this->paginated($request, $query->latest(), 'Tickets retrieved successfully.');
    }

    /** Unassigned tickets waiting for an agent, most urgent first. */
    public function queue(Request $request)
    {
        Gate::authorize('viewQueue', Ticket::class);

        return $this->paginated(
            $request,
            Ticket::unassigned()->queueOrder(),
            'Ticket queue retrieved successfully.'
        );
    }

    public function show(Request $request, Ticket $ticket)
    {
        Gate::authorize('view', $ticket);

        return $this->one($request, $ticket, 'Ticket retrieved successfully.');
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

        TicketCreated::dispatch($ticket);

        return $this->one($request, $ticket, 'Ticket created successfully.', 201);
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket)
    {
        // Authorization happens in UpdateTicketRequest (update policy).
        $ticket->update($request->validated());

        return $this->one($request, $ticket, 'Ticket updated successfully.');
    }

    public function destroy(Ticket $ticket)
    {
        Gate::authorize('delete', $ticket);

        $ticket->delete();

        return ApiResponse::success(message: 'Ticket deleted successfully.');
    }

    public function updateStatus(ChangeTicketStatusRequest $request, Ticket $ticket)
    {
        // Authorization (changeStatus policy) and transition validation
        // both happen in ChangeTicketStatusRequest.
        $ticket->transitionTo($request->enum('status', TicketStatus::class), $request->user());

        return $this->one($request, $ticket, 'Ticket status updated successfully.');
    }

    public function claim(Request $request, Ticket $ticket)
    {
        Gate::authorize('claim', $ticket);

        // The policy checked the ticket we loaded; claimBy() re-checks atomically
        // in the database in case another agent took it a moment ago.
        if (! $ticket->claimBy($request->user())) {
            return ApiResponse::error(
                message: 'This ticket has already been taken.',
                status: 409
            );
        }

        return $this->one($request, $ticket, 'Ticket claimed successfully.');
    }

    public function assign(AssignTicketRequest $request, Ticket $ticket)
    {
        // Authorization (assign policy) and agent/closed-ticket validation
        // happen in AssignTicketRequest.
        $ticket->assignTo(User::findOrFail($request->integer('agent_id')), $request->user());

        return $this->one($request, $ticket, 'Ticket assigned successfully.');
    }

    /** Paginated list response shared by index() and queue(). */
    private function paginated(Request $request, Builder $query, string $message): JsonResponse
    {
        $tickets = $query->with(self::RELATIONS)->paginate(15);

        return ApiResponse::success(
            data: TicketResource::collection($tickets)->resolve($request),
            message: $message,
            meta: [
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'per_page' => $tickets->perPage(),
                'total' => $tickets->total(),
            ]
        );
    }

    /** Single ticket response (reloads the relations the resource needs). */
    private function one(Request $request, Ticket $ticket, string $message, int $status = 200): JsonResponse
    {
        $ticket->load(self::RELATIONS);

        return ApiResponse::success(
            data: (new TicketResource($ticket))->resolve($request),
            message: $message,
            status: $status
        );
    }
}
