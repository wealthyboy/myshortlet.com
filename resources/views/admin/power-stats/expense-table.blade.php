<div class="us-table us-expense-table">
    <table class="table table-striped">
        <thead>
            <tr>
                @foreach($columns as $column)
                    <th scope="col">{{ $column }}</th>
                @endforeach
                <th scope="col">Receipts</th>
                <th scope="col">Actions</th>
            </tr>
        </thead>
        <tbody data-us-expense-rows>
            @forelse($expenses as $expense)
                @include('admin.power-stats.expense-row', ['kind' => $kind, 'expense' => $expense])
            @empty
                <tr data-us-expense-empty><td colspan="{{ count($columns) + 2 }}">{{ $empty }}</td></tr>
            @endforelse
        </tbody>
    </table>
    <template data-us-empty-template>
        <tr data-us-expense-empty><td colspan="{{ count($columns) + 2 }}">{{ $empty }}</td></tr>
    </template>
</div>
