// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'notice.dart';

part 'data37.g.dart';

@JsonSerializable()
class Data37 {
  const Data37({required this.notice});

  factory Data37.fromJson(Map<String, Object?> json) => _$Data37FromJson(json);

  final Notice? notice;

  Map<String, Object?> toJson() => _$Data37ToJson(this);
}
