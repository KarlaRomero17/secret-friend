import 'package:amigo_secreto/core/router/app_router.dart';
import 'package:amigo_secreto/core/theme/app_theme.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

void main() {
  runApp(const ProviderScope(child: AmigoSecretoApp()));
}

class AmigoSecretoApp extends ConsumerWidget {
  const AmigoSecretoApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final router = ref.watch(appRouterProvider);

    return MaterialApp.router(
      title: 'Amigo Secreto',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(),
      routerConfig: router,
    );
  }
}
