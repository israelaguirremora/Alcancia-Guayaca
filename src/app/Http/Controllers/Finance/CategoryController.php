<?php

namespace App\Http\Controllers\Finance;

use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\DeleteCategoryRequest;
use App\Http\Requests\Finance\StoreCategoryRequest;
use App\Http\Requests\Finance\UpdateCategoryRequest;
use App\Models\Category;
use App\Presenters\CategoryPresenter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    public function index(CategoryPresenter $presenter): Response
    {
        return Inertia::render('categories/index', $presenter->index());
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->categories->create($request->validated('name'), $request->kind(), $request->parent()),
            'Categoría creada.',
        );
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->categories->rename($category, $request->validated('name')),
            'Categoría renombrada.',
        );
    }

    public function archive(Category $category): RedirectResponse
    {
        return $this->attempt(fn () => $this->categories->archive($category), 'Categoría archivada.');
    }

    public function unarchive(Category $category): RedirectResponse
    {
        return $this->attempt(fn () => $this->categories->unarchive($category), 'Categoría desarchivada.');
    }

    /**
     * Read-only data for the delete dialog: children and active movements of the tree.
     */
    public function deletion(Category $category): JsonResponse
    {
        return response()->json($this->categories->deletionSummary($category));
    }

    public function destroy(DeleteCategoryRequest $request, Category $category): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->categories->delete($category, $request->resolution(), $request->target()),
            $request->resolution() === CategoryService::DELETE_ARCHIVE ? 'Categoría archivada.' : 'Categoría borrada.',
        );
    }

    /**
     * Run a domain action; a FinanceException becomes a general form error.
     */
    private function attempt(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (FinanceException $exception) {
            return back()->withErrors(['form' => $exception->getMessage()])->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $success]);

        return to_route('categories.index');
    }
}
