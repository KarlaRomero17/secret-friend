import 'package:amigo_secreto/features/dashboard/data/models/dashboard_summary.dart';
import 'package:amigo_secreto/features/dashboard/data/repositories/dashboard_repository.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final dashboardSummaryProvider = FutureProvider.autoDispose<DashboardSummary>(
  (ref) => ref.watch(dashboardRepositoryProvider).fetchSummary(),
);
