// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill5.dart';
import 'order8.dart';

part 'data325.g.dart';

@JsonSerializable()
class Data325 {
  const Data325({required this.bill, required this.copy, required this.order});

  factory Data325.fromJson(Map<String, Object?> json) =>
      _$Data325FromJson(json);

  final Bill5 bill;
  final bool copy;
  final Order8 order;

  Map<String, Object?> toJson() => _$Data325ToJson(this);
}
