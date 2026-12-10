import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

/// Merender bar watermark gelap semi-transparan di bagian bawah foto bukti checkpoint:
/// [Tanggal] • [Jam] WIB | [Lat, Lng] | [Nama Checkpoint] | [No. DO] | LIVE TRACKING PJL
Future<String> applyCheckpointWatermark({
  required String sourcePath,
  required String doNumber,
  required String checkpointLabel,
  required double latitude,
  required double longitude,
  DateTime? timestamp,
}) async {
  try {
    final file = File(sourcePath);
    if (!await file.exists()) return sourcePath;

    final bytes = await file.readAsBytes();
    final codec = await ui.instantiateImageCodec(bytes);
    final frame = await codec.getNextFrame();
    final image = frame.image;

    final width = image.width.toDouble();
    final height = image.height.toDouble();
    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder, Rect.fromLTWH(0, 0, width, height));

    canvas.drawImage(image, Offset.zero, Paint());

    final barHeight = (height * 0.13).clamp(84.0, 170.0);
    final barTop = height - barHeight;
    final barPaint = Paint()..color = const Color(0xD40F172A);
    canvas.drawRect(Rect.fromLTWH(0, barTop, width, barHeight), barPaint);

    // Garis aksen atas tipis
    final accentPaint = Paint()..color = const Color(0xFF144485);
    canvas.drawRect(Rect.fromLTWH(0, barTop, width, 4), accentPaint);

    final wibTime = (timestamp ?? DateTime.now()).toUtc().add(
      const Duration(hours: 7),
    );
    final dateStr = DateFormat('dd MMM yyyy • HH:mm', 'id_ID').format(wibTime);
    final coordStr =
        '${latitude.toStringAsFixed(5)}, ${longitude.toStringAsFixed(5)}';

    final fontSizePrimary = (width * 0.026).clamp(16.0, 32.0);
    final fontSizeSecondary = (width * 0.022).clamp(14.0, 26.0);
    final padX = (width * 0.032).clamp(16.0, 36.0);

    // Titik hijau indikator Live Tracking
    final dotRadius = (fontSizePrimary * 0.32).clamp(5.0, 10.0);
    final dotCenter = Offset(padX + dotRadius, barTop + barHeight * 0.34);
    canvas.drawCircle(dotCenter, dotRadius, Paint()..color = const Color(0xFF16A34A));

    final line1 = TextPainter(
      text: TextSpan(
        text: '$dateStr WIB  |  $coordStr',
        style: TextStyle(
          color: Colors.white,
          fontSize: fontSizePrimary,
          fontWeight: FontWeight.w700,
        ),
      ),
      textDirection: ui.TextDirection.ltr,
      maxLines: 1,
      ellipsis: '...',
    )..layout(maxWidth: width - padX * 2 - dotRadius * 3.2);
    line1.paint(
      canvas,
      Offset(padX + dotRadius * 2.8, barTop + barHeight * 0.34 - line1.height / 2),
    );

    final line2 = TextPainter(
      text: TextSpan(
        text: '$checkpointLabel  |  $doNumber  |  LIVE TRACKING PJL',
        style: TextStyle(
          color: const Color(0xFFE2E8F0),
          fontSize: fontSizeSecondary,
          fontWeight: FontWeight.w600,
        ),
      ),
      textDirection: ui.TextDirection.ltr,
      maxLines: 1,
      ellipsis: '...',
    )..layout(maxWidth: width - padX * 2);
    line2.paint(
      canvas,
      Offset(padX, barTop + barHeight * 0.72 - line2.height / 2),
    );

    final picture = recorder.endRecording();
    final rendered = await picture.toImage(image.width, image.height);
    final pngBytes = await rendered.toByteData(format: ui.ImageByteFormat.png);
    image.dispose();
    rendered.dispose();
    if (pngBytes == null) return sourcePath;

    final tempDir = await getTemporaryDirectory();
    final outName =
        'pjl_wm_${DateTime.now().millisecondsSinceEpoch}_${p.basenameWithoutExtension(sourcePath)}.png';
    final outFile = File(p.join(tempDir.path, outName));
    await outFile.writeAsBytes(pngBytes.buffer.asUint8List(), flush: true);
    return outFile.path;
  } catch (_) {
    return sourcePath;
  }
}
