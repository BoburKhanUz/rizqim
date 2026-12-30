// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'kind5.dart';

part 'lines58.g.dart';

@JsonSerializable()
class Lines58 {
  const Lines58({required this.kind, required this.label, required this.value});

  factory Lines58.fromJson(Map<String, Object?> json) =>
      _$Lines58FromJson(json);

  final Kind5 kind;
  final String label;
  final String value;

  Map<String, Object?> toJson() => _$Lines58ToJson(this);
}
