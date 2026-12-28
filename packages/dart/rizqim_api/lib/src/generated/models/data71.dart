// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'notice.dart';

part 'data71.g.dart';

@JsonSerializable()
class Data71 {
  const Data71({required this.notice});

  factory Data71.fromJson(Map<String, Object?> json) => _$Data71FromJson(json);

  final Notice? notice;

  Map<String, Object?> toJson() => _$Data71ToJson(this);
}
