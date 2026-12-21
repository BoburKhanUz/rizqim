// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows5.g.dart';

@JsonSerializable()
class Rows5 {
  const Rows5({
    required this.hour,
    required this.orders,
    required this.delivered,
    required this.revenue,
  });

  factory Rows5.fromJson(Map<String, Object?> json) => _$Rows5FromJson(json);

  final int hour;
  final int orders;
  final int delivered;
  final String revenue;

  Map<String, Object?> toJson() => _$Rows5ToJson(this);
}
