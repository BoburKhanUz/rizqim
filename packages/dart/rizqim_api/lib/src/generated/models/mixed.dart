// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'mixed.g.dart';

@JsonSerializable()
class Mixed {
  const Mixed({required this.cost, required this.share});

  factory Mixed.fromJson(Map<String, Object?> json) => _$MixedFromJson(json);

  final String cost;
  final String? share;

  Map<String, Object?> toJson() => _$MixedToJson(this);
}
