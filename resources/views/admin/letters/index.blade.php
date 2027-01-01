@extends('admin.layouts.app')
@section('content')
<div class="container-fluid"><h2>Letters</h2>@include('admin.letters.messages')
<p><a class="btn btn-primary" href="{{ route('admin.letters.create') }}">Write Letter</a> <a class="btn btn-default" href="{{ route('admin.letterhead.edit') }}">Letterhead Settings</a></p>
<form method="GET"><label for="letter-search">Find a subject or recipient</label><input id="letter-search" class="form-control" name="search" maxlength="200" value="{{ request('search') }}"><button class="btn btn-default" type="submit">Search</button> <a href="{{ route('admin.letters.index') }}">Reset</a></form>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Reference</th><th>Date</th><th>Recipient</th><th>Subject</th><th>Actions</th></tr></thead><tbody>
@forelse($letters as $letter)<tr><td>{{ $letter->reference }}</td><td>{{ $letter->date->format('d M Y') }}</td><td style="white-space:pre-line">{{ $letter->recipient }}</td><td>{{ $letter->subject }}</td><td><a class="btn btn-sm btn-default" href="{{ route('admin.letters.edit',$letter) }}">Open / Edit</a> <a class="btn btn-sm btn-primary" href="{{ route('admin.letters.pdf',$letter) }}">Download PDF</a></td></tr>
@empty<tr><td colspan="5">No letters yet. Select Write Letter to begin.</td></tr>@endforelse
</tbody></table></div>{{ $letters->links() }}</div>
@endsection
