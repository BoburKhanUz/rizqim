// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order_status.dart';

part 'by_status2.g.dart';

@JsonSerializable()
class ByStatus2 {
  const ByStatus2({
    required this.status,
    required this.label,
    required this.count,
  });

  factory ByStatus2.fromJson(Map<String, Object?> json) =>
      _$ByStatus2FromJson(json);

  final OrderStatus status;
  final String label;
  final int count;

  Map<String, Object?> toJson() => _$ByStatus2ToJson(this);
}
