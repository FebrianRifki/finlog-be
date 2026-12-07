<?php

namespace App\Http\Controllers;

use App\Models\AllocationItem;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AllocationItemController extends Controller
{
    /**
     * Display a listing of allocation items for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = AllocationItem::with('category')
                ->whereHas('category', function ($query) {
                    $query->where('user_id', auth()->id());
                });

            if ($request->filled('category_id')) {
                $query->where('category_id', $request->query('category_id'));
            }

            $items = $query->get();

            return $this->successResponse('Allocation items retrieved successfully', $items);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve allocation items', 500, $e->getMessage());
        }
    }

    /**
     * Store a newly created allocation item in storage.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'category_id' => [
                    'required',
                    'integer',
                    Rule::exists('categories', 'id')
                        ->where('user_id', auth()->id())
                        ->whereNull('deleted_at'),
                ],
                'name' => 'required|string|max:255',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            $allocationItem = AllocationItem::create([
                'category_id' => $request->category_id,
                'name'        => $request->name,
            ]);

            $allocationItem->load('category');

            return $this->successResponse('Allocation item created successfully', $allocationItem, 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create allocation item', 500, $e->getMessage());
        }
    }

    /**
     * Display the specified allocation item.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $allocationItem = AllocationItem::with(['category', 'budgetAllocations'])
                ->whereHas('category', function ($query) {
                    $query->where('user_id', auth()->id());
                })
                ->findOrFail($id);

            return $this->successResponse('Allocation item retrieved successfully', $allocationItem);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Allocation item not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve allocation item', 500, $e->getMessage());
        }
    }

    /**
     * Update the specified allocation item in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $allocationItem = AllocationItem::whereHas('category', function ($query) {
                $query->where('user_id', auth()->id());
            })->findOrFail($id);

            $validator = Validator::make($request->all(), [
                'category_id' => [
                    'sometimes',
                    'required',
                    'integer',
                    Rule::exists('categories', 'id')
                        ->where('user_id', auth()->id())
                        ->whereNull('deleted_at'),
                ],
                'name' => 'sometimes|required|string|max:255',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            $allocationItem->update($request->only(['category_id', 'name']));
            $allocationItem->load('category');

            return $this->successResponse('Allocation item updated successfully', $allocationItem);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Allocation item not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to update allocation item', 500, $e->getMessage());
        }
    }

    /**
     * Remove the specified allocation item from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $allocationItem = AllocationItem::whereHas('category', function ($query) {
                $query->where('user_id', auth()->id());
            })->findOrFail($id);

            $allocationItem->delete();

            return $this->successResponse('Allocation item deleted successfully', null);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Allocation item not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to delete allocation item', 500, $e->getMessage());
        }
    }
}
