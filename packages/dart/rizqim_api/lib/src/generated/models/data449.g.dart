// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data449.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data449 _$Data449FromJson(Map<String, dynamic> json) => Data449(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data449ToJson(Data449 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
