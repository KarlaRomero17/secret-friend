class NotificationItem {
  const NotificationItem({
    required this.id,
    required this.drawId,
    required this.participantId,
    this.participantName,
    this.phoneMasked,
    this.channel = 'whatsapp',
    required this.status,
    this.statusLabel,
    this.attempts = 0,
    this.errorMessage,
    this.sentAt,
    this.deliveredAt,
    this.readAt,
    this.revealUrl,
  });

  final int id;
  final int drawId;
  final int participantId;
  final String? participantName;
  final String? phoneMasked;
  final String channel;
  final String status;
  final String? statusLabel;
  final int attempts;
  final String? errorMessage;
  final DateTime? sentAt;
  final DateTime? deliveredAt;
  final DateTime? readAt;
  final String? revealUrl;

  bool get isFailed => status == 'failed';

  bool get isSms => channel == 'sms';
  bool get isLink => channel == 'link';

  String get channelLabel {
    if (isSms) return 'SMS';
    if (isLink) return 'Enlace';
    return 'WhatsApp';
  }

  String get label {
    if (statusLabel != null && statusLabel!.isNotEmpty) return statusLabel!;
    return switch (status) {
      'pending' => 'Pendiente',
      'queued' => 'En cola',
      'sent' => 'Enviado',
      'delivered' => 'Entregado',
      'read' => 'Leído',
      'failed' => 'Fallido',
      'simulated' => 'Simulado',
      _ => status,
    };
  }

  factory NotificationItem.fromJson(Map<String, dynamic> json) {
    DateTime? parse(String key) =>
        json[key] == null ? null : DateTime.tryParse(json[key] as String);

    return NotificationItem(
      id: (json['id'] as num).toInt(),
      drawId: (json['draw_id'] as num).toInt(),
      participantId: (json['participant_id'] as num).toInt(),
      participantName: json['participant_name'] as String?,
      phoneMasked: json['phone_masked'] as String?,
      channel: (json['channel'] as String?) ?? 'whatsapp',
      status: json['status'] as String,
      statusLabel: json['status_label'] as String?,
      attempts: (json['attempts'] as num?)?.toInt() ?? 0,
      errorMessage: json['error_message'] as String?,
      sentAt: parse('sent_at'),
      deliveredAt: parse('delivered_at'),
      readAt: parse('read_at'),
      revealUrl: json['reveal_url'] as String?,
    );
  }
}
