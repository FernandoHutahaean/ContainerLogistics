import 'package:container_driver/core/theme/app_theme.dart';
import 'package:container_driver/shared/widgets/status_badge.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter/material.dart';

void main() {
  testWidgets('status badge includes readable status text', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: buildAppTheme(),
        home: const Scaffold(
          body: Center(
            child: StatusBadge(status: 'in_transit', label: 'Dalam perjalanan'),
          ),
        ),
      ),
    );

    expect(find.text('Dalam perjalanan'), findsOneWidget);
  });
}
