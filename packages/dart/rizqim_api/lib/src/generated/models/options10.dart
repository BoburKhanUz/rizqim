// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'options10.g.dart';

@JsonSerializable()
class Options10 {
  const Options10({required this.quantity, required this.amount});

  factory Options10.fromJson(Map<String, Object?> json) =>
      _$Options10FromJson(json);

  final String? quantity;
  final String? amount;

  Map<String, Object?> toJson() => _$Options10ToJson(this);
}
