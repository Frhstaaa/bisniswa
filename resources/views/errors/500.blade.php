@extends('errors.layout')

@section('code', '500')
@section('title', 'Terjadi Gangguan Server')
@section('message', 'Sistem sedang mengalami kendala teknis internal. Tim kami sedang meninjau masalah ini. Silakan coba beberapa saat lagi.')
@section('actions')
    <button type="button" onclick="window.location.reload()" class="btn btn-primary">Coba Lagi</button>
@endsection
