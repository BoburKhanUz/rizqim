// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'excess_short.g.dart';

@JsonSerializable()
class ExcessShort {
  const ExcessShort({required this.expectedCash});

  factory ExcessShort.fromJson(Map<String, Object?> json) =>
      _$ExcessShortFromJson(json);

  @JsonKey(name: 'expected_cash')
  final String expectedCash;

  Map<String, Object?> toJson() => _$ExcessShortToJson(this);
}
