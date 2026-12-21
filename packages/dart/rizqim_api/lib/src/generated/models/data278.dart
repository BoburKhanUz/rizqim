// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill5.dart';
import 'order8.dart';

part 'data278.g.dart';

@JsonSerializable()
class Data278 {
  const Data278({required this.bill, required this.copy, required this.order});

  factory Data278.fromJson(Map<String, Object?> json) =>
      _$Data278FromJson(json);

  final Bill5 bill;
  final bool copy;
  final Order8 order;

  Map<String, Object?> toJson() => _$Data278ToJson(this);
}
