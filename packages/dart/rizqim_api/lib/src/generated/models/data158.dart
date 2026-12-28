// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store3.dart';
import 'period2.dart';
import 'accounts.dart';
import 'summary4.dart';
import 'net.dart';
import 'info.dart';
import 'checks2.dart';

part 'data158.g.dart';

@JsonSerializable()
class Data158 {
  const Data158({
    required this.store,
    required this.period,
    required this.accounts,
    required this.summary,
    required this.net,
    required this.info,
    required this.checks,
  });

  factory Data158.fromJson(Map<String, Object?> json) =>
      _$Data158FromJson(json);

  final Store3 store;
  final Period2 period;
  final Accounts accounts;
  final List<Summary4> summary;
  final Net net;
  final Info info;
  final Checks2 checks;

  Map<String, Object?> toJson() => _$Data158ToJson(this);
}
