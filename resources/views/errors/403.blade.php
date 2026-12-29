@extends('errors.layout')

@section('code', '403')
@section('title', 'Akses Ditolak')
@section('message', 'Anda tidak memiliki izin untuk mengakses halaman ini. Pastikan Anda masuk menggunakan akun yang sesuai.')
@section('actions')
    <a href="{{ url('/dashboard') }}" class="btn btn-primary">Ke Dashboard</a>
@endsection
