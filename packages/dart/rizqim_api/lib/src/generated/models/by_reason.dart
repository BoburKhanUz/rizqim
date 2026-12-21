// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'by_reason.g.dart';

@JsonSerializable()
class ByReason {
  const ByReason({
    required this.reason,
    required this.label,
    required this.count,
    required this.lostRevenue,
  });

  factory ByReason.fromJson(Map<String, Object?> json) =>
      _$ByReasonFromJson(json);

  final String reason;
  final String label;
  final int count;
  @JsonKey(name: 'lost_revenue')
  final String lostRevenue;

  Map<String, Object?> toJson() => _$ByReasonToJson(this);
}
