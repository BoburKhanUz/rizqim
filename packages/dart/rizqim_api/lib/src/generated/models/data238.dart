// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items14.dart';

part 'data238.g.dart';

@JsonSerializable()
class Data238 {
  const Data238({required this.items, required this.total});

  factory Data238.fromJson(Map<String, Object?> json) =>
      _$Data238FromJson(json);

  final List<Items14> items;
  final String total;

  Map<String, Object?> toJson() => _$Data238ToJson(this);
}
