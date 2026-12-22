// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order10.dart';
import 'bills2.dart';
import 'refunds4.dart';

part 'data330.g.dart';

@JsonSerializable()
class Data330 {
  const Data330({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data330.fromJson(Map<String, Object?> json) =>
      _$Data330FromJson(json);

  final Order10 order;
  final List<Bills2> bills;
  final List<Refunds4> refunds;

  Map<String, Object?> toJson() => _$Data330ToJson(this);
}
