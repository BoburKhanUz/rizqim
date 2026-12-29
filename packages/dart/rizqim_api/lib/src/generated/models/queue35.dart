// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'queue35.g.dart';

@JsonSerializable()
class Queue35 {
  const Queue35({this.size, this.oldestAt});

  factory Queue35.fromJson(Map<String, Object?> json) =>
      _$Queue35FromJson(json);

  final int? size;
  @JsonKey(name: 'oldest_at')
  final DateTime? oldestAt;

  Map<String, Object?> toJson() => _$Queue35ToJson(this);
}
