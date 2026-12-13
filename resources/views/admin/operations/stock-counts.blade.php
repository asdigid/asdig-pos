@extends('admin.page', ['title' => 'Stock counts', 'description' => 'Count and adjust inventory by location.'])

@section('workspace')
    <div class="stock-count-workspace">
        @include('register.stock-counts-content', ['adminStock' => true])
    </div>
@endsection
