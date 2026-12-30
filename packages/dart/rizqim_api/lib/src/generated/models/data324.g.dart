// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data324.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data324 _$Data324FromJson(Map<String, dynamic> json) => Data324(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  balances: (json['balances'] as List<dynamic>)
      .map((e) => Balances.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary9.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data324ToJson(Data324 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'balances': instance.balances,
  'summary': instance.summary,
};
