<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreStaffRequest;
use App\Http\Requests\Clinic\UpdateStaffRequest;
use App\Http\Resources\Api\V1\StaffResource;
use App\Models\User;
use App\Services\Staff\StaffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StaffController extends Controller
{
    public function __construct(private readonly StaffService $staff) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        return StaffResource::collection($this->staff->paginate(is_string($request->query('role')) ? $request->query('role') : null));
    }

    public function store(StoreStaffRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $member = $this->staff->create($request->validated());

        return (new StaffResource($member))->response()->setStatusCode(201);
    }

    public function show(string $id): StaffResource
    {
        $member = $this->staff->find($id);
        $this->authorize('view', $member);

        return new StaffResource($member);
    }

    public function update(UpdateStaffRequest $request, string $id): StaffResource
    {
        $member = $this->staff->find($id);
        $this->authorize('update', $member);

        // Deactivating yourself would lock the owner out.
        abort_if(
            $member->id === $request->user()->id && $request->has('is_active') && ! $request->boolean('is_active'),
            422,
            'You cannot deactivate your own account.',
        );

        return new StaffResource($this->staff->update($member, $request->validated()));
    }
}
