// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunded_count.g.dart';

@JsonSerializable()
class RefundedCount {
  const RefundedCount({required this.absolute, required this.percent});

  factory RefundedCount.fromJson(Map<String, Object?> json) =>
      _$RefundedCountFromJson(json);

  final int absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$RefundedCountToJson(this);
}
