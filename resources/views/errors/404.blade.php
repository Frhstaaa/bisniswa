@extends('errors.layout')

@section('code', '404')
@section('title', 'Halaman Tidak Ditemukan')
@section('message', 'Maaf, halaman yang Anda tuju tidak tersedia atau telah dipindahkan.')
@section('actions')
    <a href="{{ url('/dashboard') }}" class="btn btn-primary">Ke Dashboard</a>
@endsection
