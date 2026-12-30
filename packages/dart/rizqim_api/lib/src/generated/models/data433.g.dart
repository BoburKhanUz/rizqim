// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data433.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data433 _$Data433FromJson(Map<String, dynamic> json) => Data433(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data433ToJson(Data433 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
