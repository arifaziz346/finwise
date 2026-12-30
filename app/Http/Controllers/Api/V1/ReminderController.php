<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\CrudController;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use App\Models\Reminder;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    use CrudController;
    protected string $modelClass = Reminder::class;

    public function summary(Request $request)
    {
        $reminders = Reminder::where('user_id', $request->user()->id);
        $pending = (clone $reminders)->where('is_paid', false);
        $today = $request->validate([
            'today' => ['sometimes', 'date_format:Y-m-d'],
        ])['today'] ?? now()->toDateString();

        return response()->json([
            'total' => (clone $reminders)->count(),
            'overdue' => (clone $pending)->whereDate('due_date', '<', $today)->count(),
            'today' => (clone $pending)->whereDate('due_date', $today)->count(),
            'upcoming' => (clone $pending)->whereDate('due_date', '>', $today)->count(),
            'completed' => (clone $reminders)->where('is_paid', true)->count(),
        ]);
    }

    public function markPaid(Request $request, int $id)
    {
        $reminder = Reminder::where('user_id', $request->user()->id)->findOrFail($id);
        $reminder->update(['is_paid' => true]);
        return ApiResource::make($reminder->refresh());
    }

    public function markOpen(Request $request, int $id)
    {
        $reminder = Reminder::where('user_id', $request->user()->id)->findOrFail($id);
        $reminder->update(['is_paid' => false]);
        return ApiResource::make($reminder->refresh());
    }
}
