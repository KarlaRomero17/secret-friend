class ParticipantItem {
  const ParticipantItem({
    required this.id,
    required this.drawId,
    required this.name,
    required this.phone,
  });

  final int id;
  final int drawId;
  final String name;
  final String phone;

  factory ParticipantItem.fromJson(Map<String, dynamic> json) {
    return ParticipantItem(
      id: (json['id'] as num).toInt(),
      drawId: (json['draw_id'] as num).toInt(),
      name: json['name'] as String,
      phone: json['phone'] as String,
    );
  }
}
