class DashboardSummary {
  const DashboardSummary({
    this.totalDraws = 0,
    this.draftDraws = 0,
    this.activeDraws = 0,
    this.finishedDraws = 0,
    this.upcomingExchanges = 0,
    this.notificationsByStatus = const {},
  });

  final int totalDraws;
  final int draftDraws;
  final int activeDraws;
  final int finishedDraws;
  final int upcomingExchanges;
  final Map<String, int> notificationsByStatus;

  int notificationCount(String status) => notificationsByStatus[status] ?? 0;

  factory DashboardSummary.fromJson(Map<String, dynamic> json) {
    final raw = json['notifications_by_status'];
    final byStatus = <String, int>{};
    if (raw is Map<String, dynamic>) {
      raw.forEach((key, value) {
        byStatus[key] = (value as num).toInt();
      });
    }
    return DashboardSummary(
      totalDraws: (json['total_draws'] as num?)?.toInt() ?? 0,
      draftDraws: (json['draft_draws'] as num?)?.toInt() ?? 0,
      activeDraws: (json['active_draws'] as num?)?.toInt() ?? 0,
      finishedDraws: (json['finished_draws'] as num?)?.toInt() ?? 0,
      upcomingExchanges: (json['upcoming_exchanges'] as num?)?.toInt() ?? 0,
      notificationsByStatus: byStatus,
    );
  }
}
