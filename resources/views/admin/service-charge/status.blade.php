@if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{$errors->first()}}</div>@endif
<p class="ur-muted us-muted" style="margin:12px 0">Last successful synchronization: {{$lastSync ?: 'Not yet synchronized'}}</p>
@if($lastRun && $lastRun->status === 'failed')<div class="alert alert-warning">{{$lastRun->message}}</div>@endif
