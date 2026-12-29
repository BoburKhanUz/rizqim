// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill6.dart';

part 'data478.g.dart';

@JsonSerializable()
class Data478 {
  const Data478({required this.bill});

  factory Data478.fromJson(Map<String, Object?> json) =>
      _$Data478FromJson(json);

  final Bill6 bill;

  Map<String, Object?> toJson() => _$Data478ToJson(this);
}
