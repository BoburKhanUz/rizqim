// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data50.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data50 _$Data50FromJson(Map<String, dynamic> json) => Data50(
  branchId: (json['branch_id'] as num).toInt(),
  modules: Modules.fromJson(json['modules'] as Map<String, dynamic>),
  plans: (json['plans'] as List<dynamic>)
      .map((e) => e as List<dynamic>)
      .toList(),
);

Map<String, dynamic> _$Data50ToJson(Data50 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'modules': instance.modules,
  'plans': instance.plans,
};
