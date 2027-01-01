// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'receipt15.g.dart';

@JsonSerializable()
class Receipt15 {
  const Receipt15({
    required this.fiscal,
    required this.legalName,
    required this.tin,
  });

  factory Receipt15.fromJson(Map<String, Object?> json) =>
      _$Receipt15FromJson(json);

  final bool fiscal;
  @JsonKey(name: 'legal_name')
  final String? legalName;
  final String? tin;

  Map<String, Object?> toJson() => _$Receipt15ToJson(this);
}
