@php($serviceLabels=\App\Health\Models\Customer::SERVICES)
@php($serviceColors=['active'=>'green','paused'=>'orange','terminated'=>'red','deceased'=>'dark'])
<span class="badge {{ $serviceColors[$status]??'' }}">{{ $serviceLabels[$status]??$status }}</span>
