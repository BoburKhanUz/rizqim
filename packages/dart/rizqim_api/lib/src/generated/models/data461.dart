// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order16.dart';
import 'bills5.dart';
import 'refunds7.dart';

part 'data461.g.dart';

@JsonSerializable()
class Data461 {
  const Data461({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data461.fromJson(Map<String, Object?> json) =>
      _$Data461FromJson(json);

  final Order16 order;
  final List<Bills5> bills;
  final List<Refunds7> refunds;

  Map<String, Object?> toJson() => _$Data461ToJson(this);
}
