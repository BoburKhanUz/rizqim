// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items10.dart';

part 'data203.g.dart';

@JsonSerializable()
class Data203 {
  const Data203({required this.items, required this.total});

  factory Data203.fromJson(Map<String, Object?> json) =>
      _$Data203FromJson(json);

  final List<Items10> items;
  final String total;

  Map<String, Object?> toJson() => _$Data203ToJson(this);
}
