@props(['status' => 'draft', 'label' => null])

@php
    $map = [
        'draft' => ['Zinc', 'bg-zinc-100 text-zinc-700 dark:bg-zinc-500/15 dark:text-zinc-300'],
        'pending' => ['Amber', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
        'pending_approval' => ['Approval', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
        'approved' => ['Approved', 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300'],
        'invoiced' => ['Invoiced', 'bg-indigo-100 text-indigo-800 dark:bg-indigo-500/15 dark:text-indigo-300'],
        'picking' => ['Picking', 'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300'],
        'packed' => ['Packed', 'bg-violet-100 text-violet-800 dark:bg-violet-500/15 dark:text-violet-300'],
        'dispatched' => ['In transit', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
        'delivered' => ['Delivered', 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300'],
        'rejected' => ['Rejected', 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300'],
        'cancelled' => ['Cancelled', 'bg-zinc-100 text-zinc-500 dark:bg-zinc-500/15 dark:text-zinc-400'],
        'unpaid' => ['Unpaid', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
        'partial' => ['Part paid', 'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300'],
        'paid' => ['Paid', 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300'],
        'overdue' => ['Overdue', 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300'],
        'assigned' => ['Assigned', 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300'],
        'failed' => ['Failed', 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300'],
        'open' => ['Open', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
        'in_progress' => ['In progress', 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300'],
        'resolved' => ['Resolved', 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300'],
        'closed' => ['Closed', 'bg-zinc-100 text-zinc-600 dark:bg-zinc-500/15 dark:text-zinc-300'],
        'planned' => ['Planned', 'bg-zinc-100 text-zinc-600 dark:bg-zinc-500/15 dark:text-zinc-300'],
        'checked_in' => ['Checked in', 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300'],
        'completed' => ['Completed', 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300'],
        'missed' => ['Missed', 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300'],
        'high' => ['High', 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300'],
        'medium' => ['Medium', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
        'low' => ['Low', 'bg-zinc-100 text-zinc-600 dark:bg-zinc-500/15 dark:text-zinc-300'],
    ];

    [$text, $classes] = $map[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'bg-zinc-100 text-zinc-600 dark:bg-zinc-500/15 dark:text-zinc-300'];
    $text = $label ?? $text;
@endphp

<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap {{ $classes }}">
    {{ $text }}
</span>
