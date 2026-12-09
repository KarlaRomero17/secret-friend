class DrawItem {
  const DrawItem({
    required this.id,
    required this.name,
    this.description,
    required this.eventDate,
    this.budget,
    required this.status,
    this.statusLabel,
    this.drawnAt,
    this.participantsCount = 0,
    this.notificationsCount = 0,
  });

  final int id;
  final String name;
  final String? description;
  final DateTime eventDate;
  final double? budget;
  final String status;
  final String? statusLabel;
  final DateTime? drawnAt;
  final int participantsCount;
  final int notificationsCount;

  bool get isEditable => status == 'draft' || status == 'prepared';

  bool get isDrawn =>
      drawnAt != null ||
      status == 'drawn' ||
      status == 'notifying' ||
      status == 'finished';

  String get label {
    if (statusLabel != null && statusLabel!.isNotEmpty) return statusLabel!;
    return switch (status) {
      'draft' => 'Borrador',
      'prepared' => 'Preparado',
      'drawn' => 'Sorteado',
      'notifying' => 'Notificando',
      'finished' => 'Finalizado',
      _ => status,
    };
  }

  factory DrawItem.fromJson(Map<String, dynamic> json) {
    final budgetRaw = json['budget'];
    return DrawItem(
      id: (json['id'] as num).toInt(),
      name: json['name'] as String,
      description: json['description'] as String?,
      eventDate: DateTime.parse(json['event_date'] as String),
      budget: budgetRaw == null ? null : double.tryParse(budgetRaw.toString()),
      status: json['status'] as String,
      statusLabel: json['status_label'] as String?,
      drawnAt: json['drawn_at'] == null
          ? null
          : DateTime.tryParse(json['drawn_at'] as String),
      participantsCount: (json['participants_count'] as num?)?.toInt() ?? 0,
      notificationsCount: (json['notifications_count'] as num?)?.toInt() ?? 0,
    );
  }
}
