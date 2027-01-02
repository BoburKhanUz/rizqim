// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store6.dart';
import 'period2.dart';
import 'accounts.dart';
import 'summary4.dart';
import 'net.dart';
import 'info.dart';
import 'checks11.dart';

part 'data198.g.dart';

@JsonSerializable()
class Data198 {
  const Data198({
    required this.store,
    required this.period,
    required this.accounts,
    required this.summary,
    required this.net,
    required this.info,
    required this.checks,
  });

  factory Data198.fromJson(Map<String, Object?> json) =>
      _$Data198FromJson(json);

  final Store6 store;
  final Period2 period;
  final Accounts accounts;
  final List<Summary4> summary;
  final Net net;
  final Info info;
  final Checks11 checks;

  Map<String, Object?> toJson() => _$Data198ToJson(this);
}
