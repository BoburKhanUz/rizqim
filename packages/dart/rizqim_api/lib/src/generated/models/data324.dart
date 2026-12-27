// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill4.dart';
import 'order7.dart';

part 'data324.g.dart';

@JsonSerializable()
class Data324 {
  const Data324({required this.bill, required this.order});

  factory Data324.fromJson(Map<String, Object?> json) =>
      _$Data324FromJson(json);

  final Bill4 bill;
  final Order7 order;

  Map<String, Object?> toJson() => _$Data324ToJson(this);
}
