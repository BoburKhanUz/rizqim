// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'options13.g.dart';

@JsonSerializable()
class Options13 {
  const Options13({required this.quantity, required this.amount});

  factory Options13.fromJson(Map<String, Object?> json) =>
      _$Options13FromJson(json);

  final String? quantity;
  final String? amount;

  Map<String, Object?> toJson() => _$Options13ToJson(this);
}
