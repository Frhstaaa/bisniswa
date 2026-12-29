@extends('errors.layout')

@section('code', '503')
@section('title', 'Layanan Sedang Pemeliharaan')
@section('message', 'SAPA sedang dalam proses pemeliharaan berkala untuk meningkatkan kinerja dan keamanan. Mohon tunggu beberapa saat.')
@section('actions')
    <button type="button" onclick="window.location.reload()" class="btn btn-primary">Periksa Ulang</button>
@endsection
