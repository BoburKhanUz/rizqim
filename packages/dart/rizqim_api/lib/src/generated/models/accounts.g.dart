// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'accounts.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Accounts _$AccountsFromJson(Map<String, dynamic> json) => Accounts(
  wallet: Wallet.fromJson(json['wallet'] as Map<String, dynamic>),
  debt: Debt.fromJson(json['debt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$AccountsToJson(Accounts instance) => <String, dynamic>{
  'wallet': instance.wallet,
  'debt': instance.debt,
};
