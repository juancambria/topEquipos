@extends('mobile.layout')
@section('title', 'Inicio')
@section('content')
<div class="page-container mobile-home">
    <h1>Inicio</h1>
    <a class="btn btn-primario" href="{{ route('mobile.vinculacionQr') }}">📷 Vinculación QR</a>
</div>
@endsection
