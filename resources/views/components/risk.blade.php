@props(['r'])
<span class="tag {{ ['low' => 'info', 'medium' => 'warn', 'high' => 'bad'][$r] }}">{{ \App\Models\AnomalyDetection::RISKS[$r] }}</span>
