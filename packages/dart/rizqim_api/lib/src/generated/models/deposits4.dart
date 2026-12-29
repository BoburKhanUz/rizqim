// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'taken6.dart';
import 'applied3.dart';
import 'refunded7.dart';

part 'deposits4.g.dart';

@JsonSerializable()
class Deposits4 {
  const Deposits4({
    required this.taken,
    required this.applied,
    required this.refunded,
  });

  factory Deposits4.fromJson(Map<String, Object?> json) =>
      _$Deposits4FromJson(json);

  final Taken6 taken;
  final Applied3 applied;
  final Refunded7 refunded;

  Map<String, Object?> toJson() => _$Deposits4ToJson(this);
}
