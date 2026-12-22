// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period18.g.dart';

@JsonSerializable()
class Period18 {
  const Period18({required this.from, required this.to});

  factory Period18.fromJson(Map<String, Object?> json) =>
      _$Period18FromJson(json);

  final String from;
  final String? to;

  Map<String, Object?> toJson() => _$Period18ToJson(this);
}
