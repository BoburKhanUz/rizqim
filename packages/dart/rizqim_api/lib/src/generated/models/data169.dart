// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items9.dart';

part 'data169.g.dart';

@JsonSerializable()
class Data169 {
  const Data169({required this.items, required this.total});

  factory Data169.fromJson(Map<String, Object?> json) =>
      _$Data169FromJson(json);

  final List<Items9> items;
  final String total;

  Map<String, Object?> toJson() => _$Data169ToJson(this);
}
