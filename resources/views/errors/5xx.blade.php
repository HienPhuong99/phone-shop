@extends('errors::layout')

@section('code', $exception->getStatusCode())
@section('title', 'Cửa hàng đang gặp sự cố')
@section('message', 'Lỗi nằm ở phía chúng tôi, không phải do bạn. Hãy thử lại sau ít phút.')
