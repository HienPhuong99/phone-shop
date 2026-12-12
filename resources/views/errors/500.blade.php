{{-- Laravel looks for errors::500 before errors::5xx, and ships its own English one. --}}
@extends('errors::5xx')
