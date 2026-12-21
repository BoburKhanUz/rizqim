// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'by_method.g.dart';

@JsonSerializable()
class ByMethod {
  const ByMethod({
    required this.method,
    required this.collectedBy,
    required this.count,
    required this.amount,
  });

  factory ByMethod.fromJson(Map<String, Object?> json) =>
      _$ByMethodFromJson(json);

  final String method;
  @JsonKey(name: 'collected_by')
  final String collectedBy;
  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$ByMethodToJson(this);
}
