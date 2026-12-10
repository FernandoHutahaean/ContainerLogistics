import 'package:flutter/material.dart';

import 'pjl_widgets.dart';

class RequestState extends StatelessWidget {
  const RequestState.loading({super.key, this.label = 'Memuat data...'})
    : error = null,
      retry = null;
  const RequestState.error({
    super.key,
    required this.error,
    required this.retry,
  }) : label = null;

  final String? label;
  final String? error;
  final VoidCallback? retry;

  @override
  Widget build(BuildContext context) => label != null
      ? LoadingView(label: label!)
      : ErrorView(message: error!, onRetry: retry!);
}

class EmptyState extends StatelessWidget {
  const EmptyState({
    super.key,
    required this.title,
    required this.message,
    this.onRetry,
  });

  final String title;
  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) =>
      EmptyView(title: title, message: message);
}
