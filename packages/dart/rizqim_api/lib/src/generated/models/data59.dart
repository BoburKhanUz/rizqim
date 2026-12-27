// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'notice.dart';

part 'data59.g.dart';

@JsonSerializable()
class Data59 {
  const Data59({required this.notice});

  factory Data59.fromJson(Map<String, Object?> json) => _$Data59FromJson(json);

  final Notice? notice;

  Map<String, Object?> toJson() => _$Data59ToJson(this);
}
