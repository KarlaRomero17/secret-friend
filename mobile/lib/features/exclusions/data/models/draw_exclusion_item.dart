class DrawExclusionItem {
  const DrawExclusionItem({
    required this.id,
    required this.drawId,
    required this.participantId,
    required this.excludedParticipantId,
    this.participantName,
    this.excludedParticipantName,
  });

  final int id;
  final int drawId;
  final int participantId;
  final int excludedParticipantId;
  final String? participantName;
  final String? excludedParticipantName;

  factory DrawExclusionItem.fromJson(Map<String, dynamic> json) {
    return DrawExclusionItem(
      id: (json['id'] as num).toInt(),
      drawId: (json['draw_id'] as num).toInt(),
      participantId: (json['participant_id'] as num).toInt(),
      excludedParticipantId: (json['excluded_participant_id'] as num).toInt(),
      participantName: json['participant_name'] as String?,
      excludedParticipantName: json['excluded_participant_name'] as String?,
    );
  }
}
