<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') | {{ config('app.name') }}</title>
<link rel="shortcut icon" href="{{ asset('assets/images/favicon.ico') }}">
<script src="{{ asset('assets/js/layout.js') }}"></script>
<link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet" type="text/css">
<link href="{{ asset('assets/css/icons.min.css') }}" rel="stylesheet" type="text/css">
<link href="{{ asset('assets/css/app.min.css') }}" rel="stylesheet" type="text/css">
<link href="{{ asset('assets/css/custom.min.css') }}" rel="stylesheet" type="text/css">
<link href="{{ asset('css/winscan.css') }}" rel="stylesheet" type="text/css">
