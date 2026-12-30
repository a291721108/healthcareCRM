<span class="badge {{ $status==='converted'?'green':'orange' }}">{{ \App\Health\Models\Customer::DEALS[$status]??$status }}</span>
