# Roadmap de rastreamento

## Entregue nesta etapa

- PWA instalável para uso da tela do entregador como aplicativo.
- Fila local de até 100 posições por até seis horas quando não houver internet; sincronização automática ao reconectar.
- Estado visível de localização ao vivo, desatualizada ou ainda não compartilhada no mapa do gestor.

## Próximas prioridades

1. Rastreamento em segundo plano por aplicativo nativo (Android/iOS), respeitando as restrições de cada sistema operacional.
2. Retentativas persistentes no servidor e telemetria de falhas de localização.
3. Frequência adaptativa: maior em movimento e menor quando parado, para reduzir consumo de bateria e dados.
4. Alertas de operação: ausência prolongada de sinal, permanência excessiva e desvio de rota.
5. Atualização em tempo real por SSE ou WebSocket para o mapa do gestor.
6. Política LGPD configurável para consentimento, retenção e descarte de dados de localização.
7. Validação de qualidade de sinal e detecção de saltos/impossibilidades de GPS.
8. Link temporário e restrito para o cliente acompanhar a própria entrega.

## Limite atual

Navegadores móveis podem interromper geolocalização quando a página é fechada ou o sistema economiza bateria. A PWA melhora acesso e recuperação de conexão, mas não substitui um aplicativo nativo para rastreamento contínuo em segundo plano.
