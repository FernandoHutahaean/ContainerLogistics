import 'package:flutter/material.dart';

import '../../../app_theme.dart';
import '../../../shared/widgets/pjl_widgets.dart';
import '../data/job.dart';

class OrderCard extends StatelessWidget {
  const OrderCard({super.key, required this.order, required this.onTap});

  final DriverOrder order;
  final VoidCallback onTap;

  Color get _accent => switch (order.status) {
    'dalam_perjalanan' => AppColors.primary,
    'selesai' => AppColors.green,
    'dibatalkan' => AppColors.red,
    'siap_berangkat' => AppColors.sky,
    _ => AppColors.amber,
  };

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.lg);
    return Container(
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: radius,
        border: Border.all(color: AppColors.border),
        boxShadow: AppShadows.soft,
      ),
      child: ClipRRect(
        borderRadius: radius,
        child: Material(
          color: AppColors.white,
          child: InkWell(
            onTap: onTap,
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Container(width: 5, color: _accent),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(14, 14, 10, 14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  order.number,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    color: AppColors.navy,
                                    fontWeight: FontWeight.w800,
                                    fontSize: 15,
                                  ),
                                ),
                              ),
                              const SizedBox(width: 8),
                              StatusPill(order.status),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Row(
                            children: [
                              const Icon(
                                Icons.business_rounded,
                                size: 14,
                                color: AppColors.muted,
                              ),
                              const SizedBox(width: 6),
                              Expanded(
                                child: Text(
                                  order.customerName,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 13,
                                    color: AppColors.text,
                                  ),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          _RouteLine(
                            icon: Icons.trip_origin,
                            color: AppColors.primary,
                            text: order.origin,
                            textColor: AppColors.muted,
                            weight: FontWeight.w500,
                          ),
                          Padding(
                            padding: const EdgeInsets.only(left: 7),
                            child: Container(
                              width: 1.5,
                              height: 12,
                              color: AppColors.iceBorder,
                            ),
                          ),
                          _RouteLine(
                            icon: Icons.location_on_rounded,
                            color: AppColors.sky,
                            text: order.destination,
                            textColor: AppColors.text,
                            weight: FontWeight.w700,
                          ),
                          Padding(
                            padding: const EdgeInsets.only(left: 7),
                            child: Container(
                              width: 1.5,
                              height: 12,
                              color: AppColors.iceBorder,
                            ),
                          ),
                          _RouteLine(
                            icon: Icons.keyboard_return_rounded,
                            color: AppColors.green,
                            text: order.returnDepot,
                            textColor: AppColors.muted,
                            weight: FontWeight.w600,
                          ),
                          const SizedBox(height: 12),
                          Row(
                            children: [
                              Expanded(
                                child: Wrap(
                                  spacing: 6,
                                  runSpacing: 6,
                                  children: [
                                    _Meta(
                                      icon: Icons.calendar_today_outlined,
                                      label: formatDate(order.loadDate),
                                    ),
                                    _Meta(
                                      icon: Icons.inventory_2_outlined,
                                      label: order.containerSize,
                                    ),
                                    _Meta(
                                      icon: Icons.local_shipping_outlined,
                                      label: order.plateNumber,
                                    ),
                                  ],
                                ),
                              ),
                              const Icon(
                                Icons.chevron_right_rounded,
                                color: AppColors.muted,
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _RouteLine extends StatelessWidget {
  const _RouteLine({
    required this.icon,
    required this.color,
    required this.text,
    required this.textColor,
    required this.weight,
  });

  final IconData icon;
  final Color color;
  final String text;
  final Color textColor;
  final FontWeight weight;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Padding(
        padding: const EdgeInsets.only(top: 1),
        child: Icon(icon, color: color, size: 16),
      ),
      const SizedBox(width: 9),
      Expanded(
        child: Text(
          text,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
          style: TextStyle(color: textColor, fontWeight: weight, fontSize: 12),
        ),
      ),
    ],
  );
}

class _Meta extends StatelessWidget {
  const _Meta({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
    decoration: BoxDecoration(
      color: AppColors.slateSoft,
      borderRadius: BorderRadius.circular(8),
    ),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 12, color: AppColors.muted),
        const SizedBox(width: 5),
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 110),
          child: Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontSize: 10.5,
              color: AppColors.navy,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ],
    ),
  );
}
