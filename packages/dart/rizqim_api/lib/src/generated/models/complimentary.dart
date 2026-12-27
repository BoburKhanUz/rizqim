// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'complimentary.g.dart';

@JsonSerializable()
class Complimentary {
  const Complimentary({required this.count, required this.amount});

  factory Complimentary.fromJson(Map<String, Object?> json) =>
      _$ComplimentaryFromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$ComplimentaryToJson(this);
}
