// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data295.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data295 _$Data295FromJson(Map<String, dynamic> json) => Data295(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data295ToJson(Data295 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
