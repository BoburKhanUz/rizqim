// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'wallet.dart';
import 'debt.dart';

part 'accounts.g.dart';

@JsonSerializable()
class Accounts {
  const Accounts({required this.wallet, required this.debt});

  factory Accounts.fromJson(Map<String, Object?> json) =>
      _$AccountsFromJson(json);

  final Wallet wallet;
  final Debt debt;

  Map<String, Object?> toJson() => _$AccountsToJson(this);
}
