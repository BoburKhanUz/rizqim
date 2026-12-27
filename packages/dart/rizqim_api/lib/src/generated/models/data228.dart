// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items14.dart';

part 'data228.g.dart';

@JsonSerializable()
class Data228 {
  const Data228({required this.items, required this.total});

  factory Data228.fromJson(Map<String, Object?> json) =>
      _$Data228FromJson(json);

  final List<Items14> items;
  final String total;

  Map<String, Object?> toJson() => _$Data228ToJson(this);
}
