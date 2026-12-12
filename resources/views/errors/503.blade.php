{{-- Laravel looks for errors::503 before errors::5xx, and ships its own English one. --}}
@extends('errors::layout')

@section('code', 503)
@section('title', 'Cửa hàng đang bảo trì')
@section('message', 'Chúng tôi đang cập nhật cửa hàng, vài phút nữa bạn quay lại nhé.')
