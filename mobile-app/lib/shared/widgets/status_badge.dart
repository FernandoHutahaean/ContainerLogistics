import 'package:flutter/material.dart';

import 'pjl_widgets.dart';

class StatusBadge extends StatelessWidget {
  const StatusBadge({super.key, required this.status, this.label});

  final String status;
  final String? label;

  @override
  Widget build(BuildContext context) => StatusPill(
    status,
    label:
        label ??
        switch (status) {
          'in_transit' => 'Dalam perjalanan',
          'assigned' => 'Ditugaskan',
          'completed' => 'Selesai',
          _ => null,
        },
  );
}
