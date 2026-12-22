// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order11.dart';
import 'bills3.dart';
import 'refunds5.dart';

part 'data331.g.dart';

@JsonSerializable()
class Data331 {
  const Data331({
    required this.order,
    required this.bills,
    required this.refunds,
  });

  factory Data331.fromJson(Map<String, Object?> json) =>
      _$Data331FromJson(json);

  final Order11 order;
  final List<Bills3> bills;
  final List<Refunds5> refunds;

  Map<String, Object?> toJson() => _$Data331ToJson(this);
}
