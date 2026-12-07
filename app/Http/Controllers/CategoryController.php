<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CategoryController extends Controller
{
    /**
     * Display a listing of categories for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $categories = Category::with('allocations')
                ->where('user_id', auth()->id())
                ->get();

            return $this->successResponse('Categories retrieved successfully', $categories);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve categories', 500, $e->getMessage());
        }
    }

    /**
     * Store a newly created category in storage.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            $category = Category::create([
                'user_id' => auth()->id(),
                'name'    => $request->name,
            ]);

            $category->load('allocations');

            return $this->successResponse('Category created successfully', $category, 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create category', 500, $e->getMessage());
        }
    }

    /**
     * Display the specified category.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $category = Category::with('allocations')
                ->where('user_id', auth()->id())
                ->findOrFail($id);

            return $this->successResponse('Category retrieved successfully', $category);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Category not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve category', 500, $e->getMessage());
        }
    }

    /**
     * Update the specified category in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            $category = Category::where('user_id', auth()->id())->findOrFail($id);
            $category->update([
                'name' => $request->name,
            ]);

            $category->load('allocations');

            return $this->successResponse('Category updated successfully', $category);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Category not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to update category', 500, $e->getMessage());
        }
    }

    /**
     * Remove the specified category from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $category = Category::where('user_id', auth()->id())->findOrFail($id);
            $category->delete();

            return $this->successResponse('Category deleted successfully', null);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Category not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to delete category', 500, $e->getMessage());
        }
    }
}
