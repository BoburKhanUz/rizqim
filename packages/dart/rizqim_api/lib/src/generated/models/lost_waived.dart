// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lost_waived.g.dart';

@JsonSerializable()
class LostWaived {
  const LostWaived({
    required this.charge,
    required this.label,
    required this.amount,
  });

  factory LostWaived.fromJson(Map<String, Object?> json) =>
      _$LostWaivedFromJson(json);

  final String charge;
  final String label;
  final String amount;

  Map<String, Object?> toJson() => _$LostWaivedToJson(this);
}
