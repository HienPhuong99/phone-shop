@extends('errors::layout')

@section('code', $exception->getStatusCode())
@section('title', 'Không mở được trang này')
@section('message', 'Đường dẫn hoặc yêu cầu không hợp lệ. Hãy quay lại trang trước, hoặc bắt đầu từ trang chủ.')
