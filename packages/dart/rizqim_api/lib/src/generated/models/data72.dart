// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'notice.dart';

part 'data72.g.dart';

@JsonSerializable()
class Data72 {
  const Data72({required this.notice});

  factory Data72.fromJson(Map<String, Object?> json) => _$Data72FromJson(json);

  final Notice? notice;

  Map<String, Object?> toJson() => _$Data72ToJson(this);
}
