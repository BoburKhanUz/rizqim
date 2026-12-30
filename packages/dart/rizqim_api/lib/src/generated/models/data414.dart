// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data414.g.dart';

@JsonSerializable()
class Data414 {
  const Data414({required this.accepted, required this.dropped});

  factory Data414.fromJson(Map<String, Object?> json) =>
      _$Data414FromJson(json);

  final int accepted;
  final int dropped;

  Map<String, Object?> toJson() => _$Data414ToJson(this);
}
