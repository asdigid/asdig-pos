@extends('admin.page', ['title' => 'Stock transfers', 'description' => 'Dispatch and receive stock between outlets.'])

@section('workspace')
    <div class="stock-count-workspace">
        @include('register.stock-transfers-content', ['adminStock' => true])
    </div>
@endsection
