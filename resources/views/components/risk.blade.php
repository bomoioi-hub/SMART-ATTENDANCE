@props(['r'])
<span class="tag {{ ['low' => 'quiet', 'medium' => 'warn', 'high' => 'bad'][$r] }}">{{ \App\Models\AnomalyDetection::RISKS[$r] }}</span>
