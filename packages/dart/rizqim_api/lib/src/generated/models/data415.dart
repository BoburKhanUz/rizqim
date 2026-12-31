// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill4.dart';
import 'order7.dart';

part 'data415.g.dart';

@JsonSerializable()
class Data415 {
  const Data415({required this.bill, required this.order});

  factory Data415.fromJson(Map<String, Object?> json) =>
      _$Data415FromJson(json);

  final Bill4 bill;
  final Order7 order;

  Map<String, Object?> toJson() => _$Data415ToJson(this);
}
