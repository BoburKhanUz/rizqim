// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period16.g.dart';

@JsonSerializable()
class Period16 {
  const Period16({required this.from, required this.to});

  factory Period16.fromJson(Map<String, Object?> json) =>
      _$Period16FromJson(json);

  final String from;
  final String? to;

  Map<String, Object?> toJson() => _$Period16ToJson(this);
}
