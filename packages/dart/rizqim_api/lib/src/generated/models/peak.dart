// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'peak.g.dart';

@JsonSerializable()
class Peak {
  const Peak({
    required this.hour,
    required this.revenue,
    required this.payments,
  });

  factory Peak.fromJson(Map<String, Object?> json) => _$PeakFromJson(json);

  final int hour;
  final String revenue;
  final int payments;

  Map<String, Object?> toJson() => _$PeakToJson(this);
}
