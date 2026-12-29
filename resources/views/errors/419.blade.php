@extends('errors.layout')

@section('code', '419')
@section('title', 'Sesi Halaman Kedaluwarsa')
@section('message', 'Demi keamanan, sesi formulir Anda telah berakhir karena terlalu lama tidak aktif. Silakan muat ulang halaman dan coba lagi.')
@section('actions')
    <button type="button" onclick="window.location.reload()" class="btn btn-primary">Muat Ulang Halaman</button>
@endsection
