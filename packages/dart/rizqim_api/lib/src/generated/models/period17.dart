// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period17.g.dart';

@JsonSerializable()
class Period17 {
  const Period17({required this.from, required this.to});

  factory Period17.fromJson(Map<String, Object?> json) =>
      _$Period17FromJson(json);

  final String from;
  final String? to;

  Map<String, Object?> toJson() => _$Period17ToJson(this);
}
