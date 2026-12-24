<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExpenseCategoryController extends Controller
{
    public function index(Request $request): View
    {
        return view('subscriptions.categories', [
            'categories' => ExpenseCategory::query()->where('user_id', $request->user()->id)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $owner = $request->user()->id;
        $data = $request->validate([
            'name' => ['required','string','max:120',Rule::unique('expense_categories')->where('user_id',$owner)],
        ]);
        ExpenseCategory::create($data + ['user_id' => $owner]);

        return to_route('expense-categories.index')->with('status', __('subscriptions.saved'));
    }

    public function update(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        abort_unless($expenseCategory->user_id === $request->user()->id, 403);
        $data = $request->validate([
            'name' => ['required','string','max:120',Rule::unique('expense_categories')->where('user_id',$request->user()->id)->ignore($expenseCategory)],
        ]);
        $expenseCategory->update($data);

        return to_route('expense-categories.index')->with('status', __('subscriptions.saved'));
    }

    public function destroy(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        abort_unless($expenseCategory->user_id === $request->user()->id, 403);
        if (Subscription::query()->where('expense_category_id', $expenseCategory->id)->exists()) {
            throw ValidationException::withMessages(['name' => __('subscriptions.category_in_use')]);
        }
        $expenseCategory->delete();

        return to_route('expense-categories.index')->with('status', __('subscriptions.deleted'));
    }
}
