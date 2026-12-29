// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'waived.g.dart';

@JsonSerializable()
class Waived {
  const Waived({
    required this.charge,
    required this.label,
    required this.amount,
  });

  factory Waived.fromJson(Map<String, Object?> json) => _$WaivedFromJson(json);

  final String charge;
  final String label;
  final String amount;

  Map<String, Object?> toJson() => _$WaivedToJson(this);
}
