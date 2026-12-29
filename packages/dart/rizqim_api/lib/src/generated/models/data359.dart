// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'warnings14.dart';

part 'data359.g.dart';

@JsonSerializable()
class Data359 {
  const Data359({
    required this.contractNo,
    required this.text,
    required this.lines,
    required this.fields,
    required this.warnings,
  });

  factory Data359.fromJson(Map<String, Object?> json) =>
      _$Data359FromJson(json);

  @JsonKey(name: 'contract_no')
  final String? contractNo;
  final String text;
  final List<String> lines;
  final Map<String, String> fields;
  final List<Warnings14> warnings;

  Map<String, Object?> toJson() => _$Data359ToJson(this);
}
