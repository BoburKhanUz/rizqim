// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'store6.g.dart';

@JsonSerializable()
class Store6 {
  const Store6({
    required this.id,
    required this.name,
    required this.legalName,
    required this.taxNumber,
  });

  factory Store6.fromJson(Map<String, Object?> json) => _$Store6FromJson(json);

  final int id;
  final String name;
  @JsonKey(name: 'legal_name')
  final String? legalName;
  @JsonKey(name: 'tax_number')
  final String? taxNumber;

  Map<String, Object?> toJson() => _$Store6ToJson(this);
}
