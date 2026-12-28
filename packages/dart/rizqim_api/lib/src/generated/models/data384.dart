// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data384.g.dart';

@JsonSerializable()
class Data384 {
  const Data384({required this.accepted, required this.dropped});

  factory Data384.fromJson(Map<String, Object?> json) =>
      _$Data384FromJson(json);

  final int accepted;
  final int dropped;

  Map<String, Object?> toJson() => _$Data384ToJson(this);
}
