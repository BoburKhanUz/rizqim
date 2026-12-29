// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'taken10.dart';
import 'applied5.dart';
import 'refunded11.dart';

part 'deposits6.g.dart';

@JsonSerializable()
class Deposits6 {
  const Deposits6({
    required this.taken,
    required this.applied,
    required this.refunded,
  });

  factory Deposits6.fromJson(Map<String, Object?> json) =>
      _$Deposits6FromJson(json);

  final Taken10 taken;
  final Applied5 applied;
  final Refunded11 refunded;

  Map<String, Object?> toJson() => _$Deposits6ToJson(this);
}
