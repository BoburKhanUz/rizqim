// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items9.dart';

part 'data168.g.dart';

@JsonSerializable()
class Data168 {
  const Data168({required this.items, required this.total});

  factory Data168.fromJson(Map<String, Object?> json) =>
      _$Data168FromJson(json);

  final List<Items9> items;
  final String total;

  Map<String, Object?> toJson() => _$Data168ToJson(this);
}
