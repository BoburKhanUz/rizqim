// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data404.g.dart';

@JsonSerializable()
class Data404 {
  const Data404({required this.accepted, required this.dropped});

  factory Data404.fromJson(Map<String, Object?> json) =>
      _$Data404FromJson(json);

  final int accepted;
  final int dropped;

  Map<String, Object?> toJson() => _$Data404ToJson(this);
}
