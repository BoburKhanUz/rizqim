// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill6.dart';
import 'order9.dart';

part 'data403.g.dart';

@JsonSerializable()
class Data403 {
  const Data403({required this.bill, required this.copy, required this.order});

  factory Data403.fromJson(Map<String, Object?> json) =>
      _$Data403FromJson(json);

  final Bill6 bill;
  final bool copy;
  final Order9 order;

  Map<String, Object?> toJson() => _$Data403ToJson(this);
}
