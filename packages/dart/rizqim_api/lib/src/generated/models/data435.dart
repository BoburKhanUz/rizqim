// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill6.dart';
import 'order9.dart';

part 'data435.g.dart';

@JsonSerializable()
class Data435 {
  const Data435({required this.bill, required this.copy, required this.order});

  factory Data435.fromJson(Map<String, Object?> json) =>
      _$Data435FromJson(json);

  final Bill6 bill;
  final bool copy;
  final Order9 order;

  Map<String, Object?> toJson() => _$Data435ToJson(this);
}
